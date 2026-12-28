<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AmenityResource;
use App\Http\Resources\PropertyResource;
use App\Models\Amenity;
use App\Models\Order;
use App\Models\Property;
use App\Services\ExtrasPaymentService;
use Illuminate\Http\Request;

class GuestOrderController extends Controller
{
    public function portal(Request $request)
    {
        $user = $request->user();

        if (! $user->isGuest()) {
            abort(403);
        }

        $propertyIds = $user->guestRecords()->pluck('property_id')->unique()->values();
        $propertyId = $request->query('p', $propertyIds->first());

        if ($propertyId && ! $propertyIds->contains($propertyId)) {
            abort(403, 'You do not have access to this property.');
        }

        $property = Property::with(['accessPoints', 'host'])->findOrFail($propertyId);

        return response()->json([
            'property' => new PropertyResource($property),
            'amenities' => AmenityResource::collection(ExtrasPaymentService::offeredAt($property) ? $property->amenities()->where('is_active', true)->get() : collect()),
            'orders' => Order::whereIn('guest_id', $user->guestRecords()->pluck('id'))
                ->where('property_id', $propertyId)
                ->latest()
                ->get(),
        ]);
    }

    public function store(Request $request, ExtrasPaymentService $payments)
    {
        $user = $request->user();

        if (! $user->isGuest()) {
            abort(403);
        }

        $validated = $request->validate([
            'amenity_id' => 'required|exists:amenities,id',
        ]);

        ['order' => $order, 'message' => $message] = $payments->place($user, Amenity::findOrFail($validated['amenity_id']));

        return response()->json([
            'message' => $message,
            'order' => $order->load('amenity'),
        ], 201);
    }
}
