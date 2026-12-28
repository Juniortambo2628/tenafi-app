<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Property;
use App\Services\ExtrasPaymentService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Inertia\Inertia;

class GuestPortalController extends Controller
{
    /**
     * The property a signed-in user may open in the guest portal: guests only
     * where they have stayed, hosts and staff only their own properties (a
     * preview), admins any.
     *
     * @param  list<string>  $with
     */
    public static function accessibleProperty(Request $request, array $with = []): Property
    {
        $user = $request->user();
        $allowed = array_values(array_unique(array_map('intval', match (true) {
            // The latest stay opens first, also before they have been on its WiFi.
            $user->isGuest() => $user->guestRecords()->orderByRaw('COALESCE(last_connected, created_at) DESC')->latest('id')->pluck('property_id')->all(),
            $user->isStaff() => $user->staffProperties()->pluck('properties.id')->all(),
            default => $user->propertyIds(),
        })));

        $propertyId = (int) $request->query('p', $allowed[0] ?? 0);
        abort_unless(in_array($propertyId, $allowed, true), $allowed ? 403 : 404, 'You do not have access to this property.');

        return Property::with($with)->findOrFail($propertyId);
    }

    /**
     * What a guest's browser is given about the place: never the whole record,
     * which also holds the owner's account and settings.
     *
     * @return array<string, mixed>
     */
    public static function forGuest(Property $property): array
    {
        return $property->only(['id', 'name', 'address', 'splash_image_path']);
    }

    /**
     * Display the guest portal for an assigned property.
     */
    public function index(Request $request, ExtrasPaymentService $payments)
    {
        $user = $request->user();
        $property = static::accessibleProperty($request, ['accessPoints', 'host']);

        return Inertia::render('Guest/Portal', [
            'property' => static::forGuest($property) + [
                'wifi_name' => $property->accessPoints->first()?->ssid ?: $property->wifi_ssid,
                // For the "Text Your Host Directly" button.
                'host_whatsapp' => preg_replace('/\D/', '', (string) Phone::toE164($property->host?->phone_number)) ?: null,
            ],
            'amenities' => (ExtrasPaymentService::offeredAt($property) ? $property->amenities()->where('is_active', true)->get() : collect())->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'description' => $a->description,
                'price' => $a->price,
                'icon' => $a->description ? strtolower(explode(' ', $a->description)[0]) : 'star',
            ]),
            'guidebook_link' => route('guest.guidebook', ['p' => $property->id]),
            // Their other stays, to switch between.
            'stays' => $user->isGuest()
                ? Property::whereIn('id', $user->guestRecords()->pluck('property_id'))->whereKeyNot($property->id)->orderBy('name')->get(['id', 'name'])
                : [],
            'orders' => $user?->isGuest()
                ? Order::with('amenity:id,name')
                    ->whereIn('guest_id', $user->guestRecords()->pluck('id'))
                    ->where('property_id', $property->id)
                    ->latest()->take(5)->get(['id', 'amenity_id', 'total', 'status', 'payment_status', 'mpesa_receipt', 'created_at'])
                    ->map(fn (Order $o) => [...$o->only(['id', 'amenity', 'total', 'status', 'payment_status', 'created_at']), 'can_retry' => $o->canRetry()])
                : [],
            'guestPhone' => $user?->isGuest() ? $user->guestRecords()->where('property_id', $property->id)->latest()->value('phone') : null,
            'mpesaEnabled' => $payments->enabled(),
        ]);
    }
}
