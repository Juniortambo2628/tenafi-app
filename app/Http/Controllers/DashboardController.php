<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        if ($user->isGuest()) {
            return $user->guestRecords()->exists()
                ? redirect()->route('guest.portal')
                // They made a login themselves, and nobody has set an account up with it yet.
                : Inertia::render('Auth/NotSetUp', ['name' => $user->first_name]);
        }

        return redirect()->route(match ($user->role) {
            'admin' => 'admin.dashboard',
            'staff' => 'staff.dashboard',
            default => 'host.dashboard',
        });
    }
}
