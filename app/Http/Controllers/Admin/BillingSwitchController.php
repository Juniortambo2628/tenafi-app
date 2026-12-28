<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingSwitch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BillingSwitchController extends Controller
{
    public function __invoke(Request $request, BillingSwitch $billing): RedirectResponse
    {
        // The number of hosts the admin was shown: if it has changed since, they look again.
        $data = $request->validate(['on' => 'required|boolean', 'without_plan' => 'required_if:on,true|integer']);

        if (! $data['on']) {
            $billing->turnOff();

            return back()->with('success', 'Billing is off. Every host can use their dashboard.');
        }

        $state = $billing->state();
        if ($state['blocked']) {
            return back()->with('error', $state['blocked']);
        }
        if ((int) $data['without_plan'] !== $state['without_plan']) {
            return back()->with('error', 'The number of hosts without a plan has changed. Check it and try again.');
        }
        $billing->turnOn();

        return back()->with('success', 'Billing is on.');
    }
}
