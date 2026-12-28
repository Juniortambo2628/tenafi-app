<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MpesaTransaction;
use App\Models\User;
use App\Services\Billing\AccountPlan;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AdminPaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = MpesaTransaction::with('user');

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('Status', $request->status);
        }

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('MpesaReceiptNumber', 'like', "%{$search}%")
                    ->orWhere('PhoneNumber', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $transactions = $query->latest()->paginate(20);

        $stats = [
            'total' => MpesaTransaction::count(),
            'completed' => MpesaTransaction::real()->where('Status', 'completed')->count(),
            'pending' => MpesaTransaction::where('Status', 'pending')->count(),
            'failed' => MpesaTransaction::where('Status', 'failed')->count(),
            'total_revenue' => MpesaTransaction::real()->where('Status', 'completed')->sum('Amount'),
            'today_count' => MpesaTransaction::where('created_at', '>=', LocalTime::startOfDay())->count(),
        ];

        return Inertia::render('Admin/Payments/Index', [
            'transactions' => $transactions,
            'stats' => $stats,
            'filters' => $request->only(['status', 'search']),
        ]);
    }

    public function show(MpesaTransaction $transaction)
    {
        $transaction->load('user');

        return Inertia::render('Admin/Payments/Show', [
            'transaction' => $transaction,
        ]);
    }

    public function hosts()
    {
        $hosts = User::where('role', 'host')
            ->with('subscriptions', 'mpesaTransactions')
            ->get()
            ->map(function ($host) {
                $latestTransaction = $host->mpesaTransactions()->latest()->first();

                $plan = AccountPlan::for($host);

                return [
                    'id' => $host->id,
                    'name' => $host->first_name.' '.$host->last_name,
                    'email' => $host->email,
                    'phone_number' => $host->phone_number,
                    'subscribed' => $plan->state === 'off' ? $host->subscribed('default') : in_array($plan->state, ['paid', 'grace'], true),
                    'plan_state' => $plan->state,
                    'plan' => $plan->state === 'off' ? null : $plan->name(),
                    'plan_ends' => $plan->endsAt,
                    'subscription_status' => $host->subscription('default')?->stripe_status ?? 'none',
                    'total_paid' => $host->mpesaTransactions()->real()->where('Status', 'completed')->sum('Amount'),
                    'transaction_count' => $host->mpesaTransactions()->count(),
                    'last_payment' => $latestTransaction?->created_at,
                    'created_at' => $host->created_at,
                ];
            });

        return Inertia::render('Admin/Payments/Hosts', [
            'hosts' => $hosts,
        ]);
    }
}
