<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Registration;
use App\Models\User;
use App\Services\Messaging\Messenger;
use App\Services\SignupConversionService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;

class RegistrationController extends Controller
{
    public function index(Request $request)
    {
        $type = in_array($request->query('type'), Registration::TYPES, true) ? $request->query('type') : null;
        $stage = in_array($request->query('stage'), ['waiting', 'account', 'closed'], true) ? $request->query('stage') : null;
        $search = trim((string) $request->query('search'));

        $ofType = fn () => Registration::query()->when($type, fn ($q) => $q->where('type', $type));
        $inStage = fn (?string $stage) => match ($stage) {
            'waiting' => $ofType()->waiting(),
            'account' => $ofType()->withAccount(),
            'closed' => $ofType()->closed(),
            default => $ofType(),
        };

        $registrations = $inStage($stage)
            ->with('user:id,first_name,last_name,email,role')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('business_name', 'like', "%{$search}%")))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $logins = $this->logins($registrations->getCollection());
        $registrations->through(fn (Registration $r) => [
            ...$r->toArray(),
            'stage' => $r->stage(),
            // Signed up for a login themselves, but nobody has set their account up yet.
            'has_login' => ! $r->user_id && ($logins->contains(strtolower((string) $r->email)) || $logins->contains(Phone::toE164($r->phone))),
        ]);

        return Inertia::render('Admin/Registrations/Index', [
            'registrations' => $registrations,
            'filters' => ['type' => $type, 'stage' => $stage, 'search' => $search ?: null],
            'counts' => [
                'all' => $inStage(null)->count(),
                'waiting' => $inStage('waiting')->count(),
                'account' => $inStage('account')->count(),
                'closed' => $inStage('closed')->count(),
            ],
        ]);
    }

    /**
     * The emails and phone numbers of these sign-ups that already belong to a user.
     *
     * @param  Collection<int, Registration>  $registrations
     * @return Collection<int, string>
     */
    private function logins(Collection $registrations): Collection
    {
        $emails = $registrations->pluck('email')->filter()->map(fn ($e) => strtolower($e));
        $phones = $registrations->pluck('phone')->map(fn ($p) => Phone::toE164($p))->filter();

        return User::whereIn('email', $emails)->orWhereIn('phone_number', $phones)->get(['email', 'phone_number'])
            ->flatMap(fn (User $u) => [strtolower((string) $u->email), $u->phone_number])
            ->filter()
            ->values();
    }

    public function update(Request $request, Registration $registration)
    {
        $validated = $request->validate([
            // Closing or reopening only: "converted" comes from creating the account (convert), never by hand.
            'status' => 'required_without:first_name|in:active,inactive',
            // "Edit details": what the team learned on the phone (call-back leads arrive with a number only).
            'first_name' => 'sometimes|required|string|max:50',
            'last_name' => 'sometimes|nullable|string|max:50',
            'email' => 'sometimes|nullable|email|max:100',
            'business_name' => 'sometimes|nullable|string|max:150',
            'location' => 'sometimes|nullable|string|max:100',
        ]);

        $registration->update($validated);

        return redirect()->back()->with('success', 'Registration updated successfully.');
    }

    /**
     * Create the account for a sign-up (or re-send its invite).
     */
    public function convert(Request $request, Registration $registration, SignupConversionService $conversion)
    {
        $validated = $request->validate([
            'channels' => 'required|array|min:1',
            'channels.*' => 'in:email,whatsapp',
        ]);

        // A call-back request is a phone number only: someone calls first and adds their name.
        if (blank($registration->first_name)) {
            return redirect()->back()->with('error', 'Call them first: add their name with "Edit details", then create the account.');
        }

        ['user' => $user, 'sent' => $sent, 'added' => $added] = $conversion->convert($registration, $validated['channels']);

        if ($added) {
            return redirect()->back()->with('success', "{$user->first_name} already uses TenaFi, so this place is on their account now. They’ll see it when they sign in.");
        }

        $byPhone = in_array('whatsapp', $validated['channels'], true) && ! array_intersect($sent, ['whatsapp', 'sms']);

        return redirect()->back()->with(
            $sent ? 'success' : 'error',
            $sent
                ? "Account ready for {$user->first_name}. Invite sent by ".implode(' and ', array_unique($sent)).'.'
                    .($byPhone ? ' Nothing went to their phone: '.(app(Messenger::class)->canSend('whatsapp') ? 'WhatsApp and SMS couldn’t reach it.' : 'WhatsApp and SMS aren’t set up yet.') : '')
                : "Account ready for {$user->first_name}, but the invite couldn't be sent. Check the messaging settings.",
        );
    }

    public function destroy(Registration $registration)
    {
        $registration->delete();

        return redirect()->back()->with('success', 'Registration deleted successfully.');
    }
}
