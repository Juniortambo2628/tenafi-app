<?php

namespace App\Http\Controllers;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        return redirect()->route(match ($user->role) {
            'admin' => 'admin.dashboard',
            'staff' => 'staff.dashboard',
            default => 'host.dashboard',
        });
    }
}
