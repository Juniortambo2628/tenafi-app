<?php

namespace App\Http\Controllers;

use App\Mail\DeleteDetailsMail;
use App\Models\ErasureRequest;
use App\Services\HostAlertService;
use App\Support\LocalTime;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Inertia\Response;

/**
 * "Delete my details" (/delete-my-details), for anyone, without an account.
 * The answer is the same whether or not TenaFi knows them. An email is shown
 * to be theirs with the button in the email we send; a phone number is checked
 * by an admin, who deletes (Admin\DeleteRequestController).
 */
class DeleteDetailsController extends PublicPageController
{
    public function page(): Response
    {
        return $this->form();
    }

    public function store(Request $request, HostAlertService $alerts): JsonResponse
    {
        // Filled in only by a robot.
        if (filled($request->input('website'))) {
            return response()->json(['message' => 'We’ve got your request.'], 201);
        }

        $key = 'delete-details:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Too many requests. Please try again in an hour, or WhatsApp us.'], 429);
        }

        $data = ErasureRequest::tidy($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:191', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:30', 'required_without:email', function ($attribute, $value, $fail) {
                if (! Phone::isValid(Phone::toE164($value))) {
                    $fail('Enter a phone number, like 0712 345 678.');
                }
            }],
            'details' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Enter your name.',
            'email.required_without' => 'Enter your email or your phone number.',
            'phone.required_without' => 'Enter your email or your phone number.',
        ]));
        RateLimiter::hit($key, 3600);

        $erasure = ErasureRequest::openFor($data['email'], $data['phone']);
        if (! $erasure) {
            $erasure = ErasureRequest::create($data);
            // Without who it is: that stays on the page only admins open.
            $alerts->sendToAdmins('Someone asked for their details to be deleted',
                'Deal with it by '.$this->due($erasure).': '.route('admin.delete-requests.index'));
        }

        if ($erasure->email && ! $erasure->confirmed_at) {
            $this->askToConfirm($erasure);

            return response()->json(['message' => 'Check your email and press the button in it, so we know it’s you. We then delete your details by '.$this->due($erasure).'.'], 201);
        }

        return response()->json(['message' => 'We’ve got your request. We’ll call or message you to check it’s you, then delete your details by '.$this->due($erasure).'.'], 201);
    }

    /** The email's link: asks first, because email scanners open every link. */
    public function confirmPage(Request $request, ErasureRequest $erasure): Response
    {
        return $this->form(['confirm' => [
            'action' => $request->fullUrl(),
            'done' => (bool) $erasure->confirmed_at || ! $erasure->isOpen(),
            'due' => $erasure->isOpen() ? $this->due($erasure) : null,
        ]]);
    }

    public function confirm(Request $request, ErasureRequest $erasure): RedirectResponse
    {
        if ($erasure->isOpen() && ! $erasure->confirmed_at) {
            $erasure->forceFill(['confirmed_at' => now()])->save();
        }

        return redirect()->to($request->fullUrl());
    }

    private function form(array $props = []): Response
    {
        return $this->render('Public/DeleteMyDetails', $props + [
            'page' => ['slug' => 'delete-my-details', 'name' => 'Delete my details'],
            'confirm' => null,
            'days' => (int) config('okjt.privacy.erasure_days'),
        ], ['content' => [
            'meta_title' => 'Delete my details | TenaFi',
            'meta_description' => 'Ask TenaFi to delete the details you gave on a WiFi page or a form.',
        ]], '/delete-my-details', index: ! isset($props['confirm']));
    }

    /** At most one email an hour to an address, whoever asks. */
    private function askToConfirm(ErasureRequest $erasure): void
    {
        $key = 'delete-details-email:'.sha1($erasure->email);
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return;
        }
        RateLimiter::hit($key, 3600);

        $url = URL::temporarySignedRoute('delete-details.confirm', $erasure->due_at, ['erasure' => $erasure->id]);
        try {
            Mail::to($erasure->email)->send(new DeleteDetailsMail('Delete your details?', [
                'Someone asked us to delete everything we hold for this email address. If it was you, press the button.',
                'If it wasn’t, ignore this email and nothing is deleted.',
            ], ['label' => 'Yes, It’s Me', 'url' => $url], null, $erasure->name));
        } catch (\Throwable $e) {
            RateLimiter::clear($key);
            Log::error('The email to confirm a request to delete details failed', ['id' => $erasure->id, 'error' => $e::class]);
        }
    }

    private function due(ErasureRequest $erasure): string
    {
        return LocalTime::of($erasure->due_at)->format('j F Y');
    }
}
