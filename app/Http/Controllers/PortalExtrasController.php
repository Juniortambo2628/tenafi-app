<?php

namespace App\Http\Controllers;

use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Order;
use App\Models\Property;
use App\Services\ExtrasPaymentService;
use App\Support\Phone;
use App\Support\SplashDesign;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

/**
 * Extras on the page after connecting to a rental's WiFi, with no second
 * sign-in: the link is signed for the guest who has just connected and works
 * for a week (captive browsers often drop cookies, so there is no session).
 *
 * A device is known by an address others nearby can copy, so these pages never
 * show the guest's name, number or email, and the M-Pesa number is always typed.
 */
class PortalExtrasController extends Controller
{
    private const LINK_DAYS = 7;

    /** An identical order this soon after is a second tap. */
    private const SAME_ORDER_SECONDS = 60;

    public function __construct(protected ExtrasPaymentService $payments) {}

    /**
     * What the connected page and this one need to show the extras; null when
     * the place has none to offer.
     *
     * @return array{items: Collection<int, Amenity>, url: string, mpesa: bool}|null
     */
    public static function for(Guest $guest, Property $property): ?array
    {
        if (SplashDesign::isBusiness($property) || ! ExtrasPaymentService::offeredAt($property)) {
            return null;
        }
        $items = $property->amenities()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'description', 'price']);

        return $items->isEmpty() ? null : [
            'items' => $items,
            'url' => URL::temporarySignedRoute('portal.extras', now()->addDays(self::LINK_DAYS), $guest),
            'mpesa' => app(ExtrasPaymentService::class)->enabled(),
        ];
    }

    public function show(Request $request, Guest $guest)
    {
        return $this->page($request, $guest);
    }

    /** Order an extra, or (with "order") try a failed payment again. */
    public function store(Request $request, Guest $guest)
    {
        $property = $this->property($request, $guest);
        $order = $request->filled('order') ? Order::where('guest_id', $guest->id)->findOrFail($request->integer('order')) : null;
        $extra = $order ? null : $property->amenities()->where('is_active', true)->findOrFail($request->integer('extra'));
        $pays = $this->payments->enabled() && (float) ($order ?? $extra)->getAttribute($order ? 'total' : 'price') > 0;

        $request->merge(['phone' => Phone::toE164($request->input('phone'))]);
        $validator = Validator::make($request->all(), ['phone' => [$pays ? 'required' : 'nullable', 'string', function ($attribute, $value, $fail) {
            if (! Phone::isValid($value)) {
                $fail('Enter your M-Pesa number, e.g. 712 345 678.');
            }
        }]], ['phone.required' => 'Enter the M-Pesa number that will pay.']);
        if ($validator->fails()) {
            return $this->page($request, $guest, ['error' => $validator->errors()->first(), 'errorFor' => $order ? "order-{$order->id}" : "extra-{$extra->id}"], 422);
        }

        $phone = $pays ? $request->input('phone') : null;
        if ($order) {
            $this->payments->retry($order, $phone);
        } elseif (! $this->alreadyOrdered($guest, $extra)) {
            $this->payments->order($guest, $extra, $phone);
        }

        return redirect()->to($request->fullUrl(), 303);
    }

    private function alreadyOrdered(Guest $guest, Amenity $extra): bool
    {
        return Order::where('guest_id', $guest->id)->where('amenity_id', $extra->id)->where('status', 'pending')
            ->where('payment_status', '!=', 'failed')->where('created_at', '>', now()->subSeconds(self::SAME_ORDER_SECONDS))->exists();
    }

    private function property(Request $request, Guest $guest): Property
    {
        if (! $request->hasValidSignature()) {
            abort(response()->view('portal.extras-expired', [], 403));
        }

        return $guest->property()->firstOrFail();
    }

    private function page(Request $request, Guest $guest, array $with = [], int $status = 200)
    {
        $property = $this->property($request, $guest);
        $orders = Order::with('amenity:id,name')->where('guest_id', $guest->id)->where('property_id', $property->id)
            ->where('created_at', '>', now()->subDays(self::LINK_DAYS))->latest('id')->take(5)->get();
        $extras = static::for($guest, $property);
        $design = SplashDesign::forProperty($property);

        return response()->view('portal.extras', $with + [
            'property' => $property,
            'propertyName' => $property->name,
            'logoUrl' => SplashDesign::imageUrl($property->logo_path),
            'splashImageUrl' => SplashDesign::imageUrl($property->splash_image_path),
            'design' => $design,
            'params' => ['ssid' => null],
            'extras' => $extras ? ['url' => $request->fullUrl()] + $extras : null,
            'orders' => $orders,
            // Safaricom's answer takes a few seconds: look again while one is on its way.
            'waiting' => $orders->contains(fn (Order $o) => $o->payment_status === 'pending' && $o->updated_at->gt(now()->subMinutes(2))),
        ], $status);
    }
}
