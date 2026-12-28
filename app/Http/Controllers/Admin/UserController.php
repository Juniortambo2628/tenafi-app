<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Registration;
use App\Models\User;
use App\Services\Accounts\AccountCloser;
use App\Services\NotificationService;
use App\Services\SignupConversionService;
use App\Support\LocalTime;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class UserController extends Controller
{
    private const ROLES = ['admin', 'host', 'staff', 'guest'];

    public function index(Request $request)
    {
        $search = trim((string) $request->search);
        $users = User::latest()
            ->when(in_array($request->role, self::ROLES, true), fn ($q) => $q->where('role', $request->role))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->paginate(15);
        $byRole = User::selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'filters' => $request->only(['search', 'role']),
            'stats' => [
                'total' => (int) $byRole->sum(),
                'admins' => (int) ($byRole['admin'] ?? 0),
                'hosts' => (int) ($byRole['host'] ?? 0),
                'staff' => (int) ($byRole['staff'] ?? 0),
                'guests' => (int) ($byRole['guest'] ?? 0),
                'signups_waiting' => Registration::waiting()->count(),
                'new_month' => User::where('created_at', '>=', LocalTime::startOfMonth())->count(),
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Users/Create', ['places' => $this->places()]);
    }

    public function store(Request $request, SignupConversionService $invites)
    {
        $request->merge(['phone' => Phone::toE164($request->input('phone'))]);
        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => 'nullable|required_without:phone|email|unique:users,email',
            'phone' => ['nullable', 'unique:users,phone_number', fn ($attribute, $value, $fail) => Phone::isValid($value) ?: $fail('Enter a phone number such as 0712 345 678.')],
            // "business" and "event" are host accounts with their own wording and pages (App\Support\AccountType).
            'role' => 'required|in:admin,host,business,event,staff,guest',
            'property_id' => ['nullable', 'required_if:role,staff', Rule::exists('properties', 'id')->withoutTrashed()],
        ], [
            'property_id.required_if' => self::WHERE,
            'email.required_without' => 'Add an email or a phone number to send the invitation to.',
            'phone.unique' => 'Another login already uses this number.',
        ]);
        $accountType = match ($validated['role']) {
            'business' => User::ACCOUNT_BUSINESS,
            'event' => User::ACCOUNT_EVENT,
            default => User::ACCOUNT_HOST,
        };
        $validated['role'] = in_array($validated['role'], ['business', 'event'], true) ? 'host' : $validated['role'];

        $user = User::create([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'] ?? '',
            'email' => isset($validated['email']) ? strtolower($validated['email']) : null,
            'phone_number' => $validated['phone'] ?? null,
            'role' => $validated['role'],
            'account_type' => $accountType,
            'username' => Str::slug($validated['first_name']).'-'.Str::lower(Str::random(6)),
            'password' => Hash::make(Str::random(40)),
            'email_verified_at' => null,
        ]);

        if ($user->isStaff()) {
            $this->placeAt($user, $validated['property_id']);
        }

        $sent = $invites->invite($user, ['email', 'whatsapp'], $this->sender());

        NotificationService::userCreated($user, auth()->user());

        return redirect()->route('admin.users.show', $user->id)->with(...$this->said($user, $sent));
    }

    /** A new link to choose a password, for someone whose link ran out or who can't get in. */
    public function invite(User $user, SignupConversionService $invites)
    {
        abort_if($user->isGuest(), 404); // guests sign in with a code

        return back()->with(...$this->said($user, $invites->invite($user, ['email', 'whatsapp'], $this->sender())));
    }

    private const WHERE = 'Choose the property they work at. Without one they see nothing.';

    /** Every property, with whose it is, to choose from. */
    private function places(): Collection
    {
        return Property::orderBy('name')->get(['id', 'name', 'user_id'])
            ->map(fn (Property $p) => ['id' => $p->id, 'name' => $p->name, 'owner' => trim("{$p->host?->first_name} {$p->host?->last_name}")]);
    }

    /** Staff work for one host: on that host's team, at this property and any others of theirs they had. */
    private function placeAt(User $user, int $propertyId): void
    {
        $owner = Property::findOrFail($propertyId)->host;
        $theirs = $user->staffProperties()->where('properties.user_id', $owner->id)->pluck('properties.id');

        $user->update(['team_owner_id' => $owner->id, 'team_role' => 'staff', 'account_type' => $owner->account_type]);
        $user->staffProperties()->sync($theirs->push($propertyId)->unique());
        $user->clearPropertyIdsCache();
    }

    private function sender(): string
    {
        return trim(auth()->user()->first_name.' '.auth()->user()->last_name) ?: 'The TenaFi team';
    }

    /**
     * @param  list<string>  $sent
     * @return array{string, string}
     */
    private function said(User $user, array $sent): array
    {
        return $sent
            ? ['success', "Invitation sent to {$user->first_name} by ".implode(' and ', array_unique($sent)).'. It works for '.SignupConversionService::INVITE_DAYS.' days.']
            : ['error', "The invitation to {$user->first_name} couldn’t be sent. Check their email or number, and the messaging settings."];
    }

    public function show(User $user)
    {
        return Inertia::render('Admin/Users/Show', [
            'user' => $user,
            'worksAt' => $user->isStaff() ? $user->staffProperties()->orderBy('name')->pluck('name') : [],
            'places' => $this->places(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $oldRole = $user->role;

        $validated = $request->validate([
            'role' => 'required|in:admin,host,staff,guest',
            'first_name' => 'sometimes|string|max:255',
            'last_name' => 'sometimes|string|max:255',
            // Someone who works at a place already may keep it.
            'property_id' => ['nullable', Rule::requiredIf($request->input('role') === 'staff' && ! $user->staffProperties()->exists()), Rule::exists('properties', 'id')->withoutTrashed()],
        ], ['property_id.required' => self::WHERE]);
        $place = $validated['property_id'] ?? null;
        unset($validated['property_id']);

        if ($validated['role'] === 'staff' && $user->properties()->exists()) {
            return back()->with('error', "{$user->first_name} has properties of their own. Hand those over before making them staff.");
        }

        if ($validated['role'] !== 'admin' && $user->isLastAdmin()) {
            return back()->with('error', 'This is the only admin. Make someone else an admin first.');
        }

        $user->update($validated);
        if ($validated['role'] === 'staff' && $place) {
            $this->placeAt($user, $place);
        } elseif ($oldRole === 'staff' && $validated['role'] !== 'staff') {
            // No longer on a host's team.
            $user->update(['team_owner_id' => null, 'team_role' => null]);
            $user->staffProperties()->detach();
            $user->clearPropertyIdsCache();
        }

        if (isset($validated['role']) && $validated['role'] !== $oldRole) {
            NotificationService::roleChanged($user, $oldRole, $validated['role'], auth()->user());
        }

        return redirect()->back()->with('success', 'User updated successfully.');
    }

    public function destroy(User $user, AccountCloser $closer)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        try {
            $closer->close($user);
        } catch (ValidationException $e) {
            return back()->with('error', "{$user->first_name}’s account can’t be closed yet. {$e->getMessage()}");
        }

        return redirect()->route('admin.users.index')->with('success', 'Account closed.');
    }
}
