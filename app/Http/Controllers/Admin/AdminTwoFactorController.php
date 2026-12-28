<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminTwoFactor;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Whether every admin must sign in with two-factor (App\Http\Middleware\AdminTwoFactor). */
class AdminTwoFactorController extends Controller
{
    /** @return array{on: bool, ready: bool, admins: list<array{id: int, name: string, email: ?string, on: bool}>} */
    public static function state(User $admin): array
    {
        return [
            'on' => AdminTwoFactor::required(),
            // Only an admin who has it may switch it on, so nobody shuts everyone out.
            'ready' => $admin->hasTwoFactor(),
            'admins' => User::where('role', 'admin')->orderBy('first_name')->orderBy('id')->get()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => trim($user->first_name.' '.$user->last_name) ?: ($user->email ?? 'Admin'),
                'email' => $user->email,
                'on' => $user->hasTwoFactor(),
            ])->all(),
        ];
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $on = $request->validate(['on' => 'required|boolean'])['on'];

        if ($on && ! $request->user()->hasTwoFactor()) {
            return back()->with('error', 'Set up two-factor sign-in on your own account first.');
        }

        Setting::setValue(AdminTwoFactor::SETTING, $on ? '1' : '0', 'security');
        Log::notice('Two-factor sign-in for admins '.($on ? 'required' : 'no longer required'), ['by' => $request->user()->id]);

        return back()->with('success', $on ? 'Every admin now needs two-factor sign-in.' : 'Admins can choose two-factor sign-in again.');
    }
}
