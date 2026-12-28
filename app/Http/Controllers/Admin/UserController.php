<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\UserInvitationMail;
use App\Models\Registration;
use App\Models\User;
use App\Services\Accounts\AccountCloser;
use App\Services\NotificationService;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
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
        return Inertia::render('Admin/Users/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            // "business" and "event" are host accounts with their own wording and pages (App\Support\AccountType).
            'role' => 'required|in:admin,host,business,event,staff,guest',
        ]);
        $accountType = match ($validated['role']) {
            'business' => User::ACCOUNT_BUSINESS,
            'event' => User::ACCOUNT_EVENT,
            default => User::ACCOUNT_HOST,
        };
        $validated['role'] = in_array($validated['role'], ['business', 'event'], true) ? 'host' : $validated['role'];

        $user = User::create([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'account_type' => $accountType,
            'username' => strtolower($validated['first_name'].'.'.$validated['last_name']),
            'password' => Hash::make(uniqid('tena_', true)),
            'email_verified_at' => null,
        ]);

        // Send password setup email via Laravel's password reset system
        $token = Password::createToken($user);

        \Mail::to($user->email)->send(new UserInvitationMail(
            name: $user->first_name,
            role: $user->role,
            actionUrl: route('password.reset', ['token' => $token, 'email' => $user->email]),
            invitedBy: auth()->user()->name ?? auth()->user()->email,
        ));

        NotificationService::userCreated($user, auth()->user());

        return redirect()->route('admin.users.show', $user->id)
            ->with('success', "User created. Invitation email sent to {$user->email}.");
    }

    public function show(User $user)
    {
        return Inertia::render('Admin/Users/Show', [
            'user' => $user,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $oldRole = $user->role;

        $validated = $request->validate([
            'role' => 'required|in:admin,host,staff,guest',
            'first_name' => 'sometimes|string|max:255',
            'last_name' => 'sometimes|string|max:255',
        ]);

        if ($validated['role'] !== 'admin' && $user->isLastAdmin()) {
            return back()->with('error', 'This is the only admin. Make someone else an admin first.');
        }

        $user->update($validated);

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
