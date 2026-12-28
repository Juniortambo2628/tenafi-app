<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StaffDashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $propertyIds = $user->staffProperties()->pluck('properties.id');

        $properties = $user->staffProperties()
            ->withCount(['guests', 'accessPoints'])
            ->get();

        $recentGuests = Guest::whereIn('property_id', $propertyIds)
            ->latest()
            ->take(10)
            ->with('property:id,name')
            ->get();

        $waiting = Order::whereIn('property_id', $propertyIds)
            ->where('status', 'pending')->where('payment_status', '!=', 'failed');
        $pendingOrders = (clone $waiting)
            ->with(['guest:id,first_name,last_name', 'property:id,name', 'amenity:id,name'])
            ->oldest()
            ->take(50)
            ->get();

        return Inertia::render('Staff/Dashboard', [
            'properties' => $properties,
            'recentGuests' => $recentGuests,
            'pendingOrders' => $pendingOrders,
            'stats' => [
                'assignedProperties' => $properties->count(),
                'totalGuests' => Guest::whereIn('property_id', $propertyIds)->count(),
                'pendingOrders' => $waiting->count(),
            ],
        ]);
    }

    /** An order at one of their properties is done. Cancelling and payments stay with the host. */
    public function fulfil(Request $request, Order $order)
    {
        abort_unless($request->user()->staffProperties()->whereKey($order->property_id)->exists(), 404);

        // Only one still waiting: the host may have cancelled it a moment ago.
        $done = Order::whereKey($order->id)->where('status', 'pending')->where('payment_status', '!=', 'failed')->update(['status' => 'fulfilled']);

        return back()->with($done ? 'success' : 'error', $done ? 'Order marked as done.' : 'That order isn’t waiting any more.');
    }
}
