<?php

namespace App\Http\Controllers;

use App\Models\MpesaTransaction;
use App\Models\User;
use App\Services\Billing\AccountPlan;
use App\Services\Billing\PaystackVerifier;
use App\Services\Billing\PlanPricing;
use App\Services\MpesaService;
use App\Services\SubscriptionService;
use App\Support\LocalTime;
use App\Support\Phone;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SubscriptionController extends Controller
{
    private const OFF = 'Billing isn’t on yet, so there’s nothing to pay.';

    public function __construct(
        protected PlanPricing $pricing,
        protected SubscriptionService $subscriptions,
    ) {}

    /**
     * The billing page. Changing the plan selection reloads only `quote`
     * (with the selection as query params), so prices are always worked
     * out here.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $selection = $request->validate(PlanPricing::rules(optional: true));
        $account = AccountPlan::for($user);
        $places = $this->places($user);
        $quote = $this->pricing->quote(
            $selection['plan'] ?? $user->billing_plan ?? config('billing.default_plan'),
            max($places, (int) ($selection['units'] ?? $user->billing_units ?? 1)),
            $selection['cycle'] ?? $user->billing_cycle ?? 'monthly',
            PlanPricing::audience($user),
        );

        return Inertia::render('Host/Billing', [
            'paystackPublicKey' => config('services.paystack.public_key'),
            'billingLive' => PlanPricing::enforced(),
            'account' => [
                'state' => $account->state,
                'plan' => $account->name(),
                'ends_at' => $account->endsAt,
                'grace_ends' => $account->graceEnds(),
                'cancelled' => $user->plan_cancelled_at !== null,
                // Paid for already, to follow the free months.
                'next' => $account->state === 'free_months' && $user->subscription('default')?->ends_at?->gt($account->endsAt)
                    ? ['plan' => $this->subscriptions->currentQuote($user)['plan_name'], 'until' => $user->subscription('default')->ends_at] : null,
                'free_months' => $this->pricing->freeMonths(PlanPricing::audience($user)),
                'places' => $places,
                'paid_units' => $account->paidUnits(),
                'messages' => ['sent' => $account->messagesSent(), 'limit' => $account->messageLimit()],
            ],
            'mpesaTransactions' => $user->mpesaTransactions()->latest()->take(5)->get(),
            'plans' => collect($this->pricing->plans(PlanPricing::audience($user)))->map(fn ($p, $id) => $p + ['id' => $id])->values(),
            'cycles' => collect(config('billing.cycles'))->map(fn ($c, $id) => $c + ['id' => $id])->values(),
            'volumeDiscounts' => config('billing.volume_discounts'),
            // When this choice would start and end if it were paid now.
            'quote' => $quote + ['starts_at' => $this->subscriptions->startsAt($user), 'ends_at' => $this->subscriptions->endsAfter($user, $quote)],
        ]);
    }

    public function storePaystack(Request $request)
    {
        $data = $request->validate(PlanPricing::rules() + ['reference' => 'required|string|max:100']);
        if (! PlanPricing::enforced()) {
            return back()->with('error', self::OFF);
        }
        $this->coversPlaces($data, $request->user());
        $quote = $this->quoteFor($data, $request->user());

        try {
            // Each card payment counts once.
            if (SubscriptionService::cardUsed($data['reference'])) {
                return back()->with('error', 'That payment has already been used.');
            }
            if (! app(PaystackVerifier::class)->verify($data['reference'], $quote['total'], $request->user()->id)) {
                return back()->with('error', 'Payment verification failed. Please try again.');
            }

            $this->subscriptions->activateForUser($request->user(), 'paystack', $data['reference'], $quote['total'], $quote);

            return back()->with('success', 'Subscription activated successfully!');
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'That payment has already been used.');
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'We couldn’t confirm that payment. If you were charged, contact us with your payment reference.');
        }
    }

    public function storeMpesa(Request $request, MpesaService $mpesa)
    {
        $data = $request->validate(PlanPricing::rules() + [
            'phone_number' => ['required', 'string', function ($attribute, $value, $fail) {
                if (! preg_match('/^\+2547\d{8}$|^\+2541\d{8}$/', (string) Phone::toE164($value))) {
                    $fail('Enter a Safaricom number, e.g. 0712 345 678.');
                }
            }],
        ]);
        if (! PlanPricing::enforced()) {
            return back()->with('error', self::OFF);
        }
        if (AccountPlan::for($request->user())->state === 'waiting') {
            return back()->with('error', 'Your free months start when your TenaFi device is installed, so there’s nothing to pay yet.');
        }
        $this->coversPlaces($data, $request->user());
        $quote = $this->quoteFor($data, $request->user());
        $phone = Phone::toE164($data['phone_number']);

        $token = MpesaService::newCallbackToken();
        $response = $mpesa->initiateStkPush($phone, $quote['total'], MpesaService::callbackUrl('mpesa.callback', $token), 'TenaFi', 'Subscription');

        if ($response['success']) {
            MpesaTransaction::create([
                'callback_token' => $token,
                'user_id' => $request->user()->id,
                'MerchantRequestID' => $response['data']['MerchantRequestID'],
                'CheckoutRequestID' => $response['data']['CheckoutRequestID'],
                'Amount' => $quote['total'],
                'PhoneNumber' => $phone,
                'Status' => 'pending',
                'ResultDesc' => $response['data']['ResponseDescription'] ?? 'Initiated',
                'meta' => $quote,
            ]);

            return back()->with('success', 'M-Pesa request sent to your phone. Enter your PIN to pay KES '.number_format($quote['total']).'.');
        }

        return back()->with('error', $response['message'] ?? 'Failed to initiate M-Pesa payment.');
    }

    /**
     * Stop when the time paid for (or the free months) runs out. Nothing is
     * ever charged by itself, so this ends the reminders and the days of grace.
     */
    public function cancel(Request $request)
    {
        $plan = AccountPlan::for($request->user());
        abort_unless(in_array($plan->state, ['paid', 'grace', 'free_months'], true), 404);
        $request->user()->forceFill(['plan_cancelled_at' => now()])->save();

        return back()->with('success', $plan->state === 'grace'
            ? 'Your plan has ended. You’re on Free now.'
            : 'Cancelled. '.($plan->endsAt ? 'Everything works until '.LocalTime::show($this->lastDay($request->user(), $plan), 'j F Y').', then you move to Free.' : 'We’ll be in touch about when it ends.'));
    }

    /** They changed their mind. */
    public function keep(Request $request)
    {
        $request->user()->forceFill(['plan_cancelled_at' => null])->save();

        return back()->with('success', 'Your plan carries on.');
    }

    private function lastDay(User $user, AccountPlan $plan): CarbonInterface
    {
        return collect([$plan->endsAt, $user->subscription('default')?->ends_at])->filter()->max();
    }

    /** The fewest units they can pay for: the places they have. Organisers' venues don't count. */
    private function places(User $user): int
    {
        return $user->isEventAccount() ? 1 : max(1, $user->properties()->count());
    }

    /** @param  array<string, mixed>  $data */
    private function coversPlaces(array $data, User $user): void
    {
        $places = $this->places($user);
        if ((int) $data['units'] < $places) {
            throw ValidationException::withMessages(['units' => "You have {$places} places, so choose at least {$places} units."]);
        }
    }

    /** A practice payment, for admins trying the billing out. It never counts as money. */
    public function simulateMpesa(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        if (PlanPricing::enforced()) {
            return back()->with('error', 'Simulation is disabled while billing is live.');
        }

        $quote = $request->filled('plan')
            ? $this->quoteFor($request->validate(PlanPricing::rules()), $request->user())
            : $this->subscriptions->currentQuote($request->user());

        $this->subscriptions->activateForUser($request->user(), 'mpesa', MpesaTransaction::PRACTICE.Str::ulid(), $quote['total'], $quote);

        return redirect()->route('host.dashboard')->with('success', 'Subscription activated (Simulated)!');
    }

    /**
     * @param  array<string, mixed>  $data  validated plan selection
     * @return array<string, mixed>
     */
    protected function quoteFor(array $data, User $user): array
    {
        return $this->pricing->quote($data['plan'], (int) $data['units'], $data['cycle'], PlanPricing::audience($user));
    }
}
