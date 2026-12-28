<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\DeleteDetailsMail;
use App\Models\ErasureRequest;
use App\Privacy\PersonEraser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Okjt\Kit\Privacy\Privacy;

/**
 * Admin → Delete Requests: people who asked for their details to be deleted.
 * What would go is counted first, and nothing goes until the email or phone
 * is shown to be theirs.
 */
class DeleteRequestController extends Controller
{
    public function __construct(private Privacy $privacy) {}

    public function index(): Response
    {
        return Inertia::render('Admin/DeleteRequests/Index', [
            'requests' => ErasureRequest::orderByRaw('case when status = ? then 0 else 1 end', [ErasureRequest::RECEIVED])
                ->orderBy('due_at')->limit(500)->get()
                ->map(fn (ErasureRequest $r) => $r->present() + ['confirmed' => (bool) $r->confirmed_at, 'unproven' => $r->unproven()]),
            'days' => (int) config('okjt.privacy.erasure_days'),
        ]);
    }

    /** What deleting would do, for the question before it. */
    public function preview(ErasureRequest $erasure, PersonEraser $eraser): JsonResponse
    {
        abort_unless($erasure->isOpen(), 404);

        return response()->json($eraser->summary($erasure));
    }

    public function erase(Request $request, ErasureRequest $erasure): RedirectResponse
    {
        $this->mustBeOpen($erasure);
        if ($erasure->unproven()) {
            $request->validate(['checked' => 'accepted'], ['checked.accepted' => 'Check it’s theirs first, then tick the box.']);
        }

        [$email, $name] = [$erasure->email, $erasure->name];
        DB::transaction(function () use ($erasure, $request) {
            $this->privacy->erase($erasure, $request->user()->id);
            $erasure->hideContact();
        });
        $this->tell($email, $name, 'Your details are deleted', [
            'We deleted what we held for you, as you asked.',
            'If you paid for an extra, the record of the payment stays, without your name or number. Our nightly backups are replaced within 14 days.',
        ]);

        return back()->with('success', 'Deleted.'.($email ? ' They’ve been emailed.' : ''));
    }

    public function decline(Request $request, ErasureRequest $erasure): RedirectResponse
    {
        $this->mustBeOpen($erasure);
        $reason = $request->validate(['reason' => 'required|string|max:1000'], ['reason.required' => 'Say why. They’re given this reason.'])['reason'];

        $this->privacy->decline($erasure, $reason, $request->user()->id);
        $this->tell($erasure->email, $erasure->name, 'We couldn’t delete your details', [$reason]);

        return back()->with('success', 'Declined.'.($erasure->email ? ' They’ve been emailed the reason.' : ''));
    }

    private function mustBeOpen(ErasureRequest $erasure): void
    {
        if (! $erasure->isOpen()) {
            throw ValidationException::withMessages(['request' => 'This request has already been dealt with.']);
        }
    }

    private function tell(?string $email, string $name, string $heading, array $lines): void
    {
        if (! $email) {
            return;
        }
        try {
            Mail::to($email)->send(new DeleteDetailsMail($heading, $lines, null, null, $name));
        } catch (\Throwable $e) {
            Log::error('The email about a request to delete details failed', ['error' => $e::class]);
        }
    }
}
