<?php

use App\Models\AccessPoint;
use App\Models\Amenity;
use App\Models\Guest;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Property;
use App\Models\Setting;
use App\Models\User;
use App\Services\Unifi\UnifiService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/** A rental's guests order extras on the page after connecting, with no second sign-in. */
beforeEach(function () {
    Mail::fake();
    $this->host = User::factory()->host()->create();
    $this->property = Property::factory()->create(['user_id' => $this->host->id, 'name' => 'The Loft']);
    AccessPoint::factory()->create(['property_id' => $this->property->id, 'mac_address' => '11:22:33:44:55:66']);
    $this->extra = Amenity::factory()->create(['property_id' => $this->property->id, 'name' => 'Late checkout', 'price' => 2000, 'is_active' => true]);
    $this->mock(UnifiService::class, function ($mock) {
        $mock->shouldReceive('authorizeGuest')->andReturnTrue();
        $mock->shouldReceive('normalizeMac')->andReturnUsing(fn ($m) => strtolower($m));
    });
});

function joinWifi(array $with = [])
{
    return test()->post('/portal/connect', ['id' => 'aa:bb:cc:dd:ee:ff', 'ap' => '11:22:33:44:55:66', 'first_name' => 'Wanjiru', 'phone' => '0712345678', 'consent' => '1', ...$with]);
}

function mpesaOn(int $status = 200): void
{
    foreach (['mpesa_env' => 'sandbox', 'mpesa_account_type' => 'paybill', 'mpesa_shortcode' => '600100', 'mpesa_consumer_key' => 'ck', 'mpesa_consumer_secret' => Crypt::encryptString('cs'), 'mpesa_passkey' => Crypt::encryptString('pk')] as $key => $value) {
        Setting::setValue($key, $value, 'mpesa');
    }
    Http::fake(['*/oauth/*' => Http::response(['access_token' => 'tok']), '*/stkpush/*' => Http::response(['CheckoutRequestID' => 'ws_CO_1'], $status)]);
}

/** The link the connected page gives this guest. */
function extrasLink(): string
{
    preg_match('/action="([^"]*portal\/extras[^"]*)"/', joinWifi()->assertOk()->assertSee('Late checkout')->assertSee('KES 2,000')->getContent(), $found);

    return html_entity_decode($found[1]);
}

it('shows the extras after connecting, also when they were on their way somewhere', function () {
    joinWifi(['url' => 'http://example.com'])->assertOk()->assertSee('Extras for your stay')->assertSee('Late checkout')->assertSee('Continue browsing');
});

it('orders an extra to pay at the property while M-Pesa is off', function () {
    $link = extrasLink();
    $this->post($link, ['extra' => $this->extra->id])->assertStatus(303)->assertRedirect($link);
    $order = Order::sole();
    expect($order->guest_id)->toBe(Guest::sole()->id)->and($order->payment_status)->toBe('unpaid')->and((int) $order->total)->toBe(2000)
        ->and(Notification::where('user_id', $this->host->id)->where('message', 'like', '%Late checkout%')->exists())->toBeTrue();
    $this->get($link)->assertOk()->assertSee('Please pay your host directly');

    // A second tap is the same order.
    $this->post($link, ['extra' => $this->extra->id]);
    expect(Order::count())->toBe(1);
});

it('sends the M-Pesa prompt to the number they type, and never fills one in', function () {
    mpesaOn();
    $link = extrasLink();
    $this->post($link, ['extra' => $this->extra->id])->assertStatus(422)->assertSee('Enter the M-Pesa number');
    $this->post($link, ['extra' => $this->extra->id, 'phone' => '12'])->assertStatus(422)->assertSee('Enter your M-Pesa number');
    expect(Order::count())->toBe(0);

    $this->post($link, ['extra' => $this->extra->id, 'phone' => '722000111'])->assertStatus(303);
    expect(Order::sole()->payer_phone)->toBe('+254722000111')->and(Order::sole()->payment_status)->toBe('pending');
    $this->get($link)->assertSee('enter your M-Pesa PIN')->assertDontSee('712345678')->assertDontSee('722000111')->assertDontSee('Wanjiru');
});

it('lets them try a failed payment again', function () {
    mpesaOn();
    $link = extrasLink();
    $this->post($link, ['extra' => $this->extra->id, 'phone' => '722000111']);
    $order = tap(Order::sole())->update(['payment_status' => 'failed']);
    $this->get($link)->assertSee('Try again');
    $this->post($link, ['order' => $order->id, 'phone' => '722000222'])->assertStatus(303);
    expect($order->fresh()->payment_status)->toBe('pending')->and($order->fresh()->payer_phone)->toBe('+254722000222')->and(Order::count())->toBe(1);
});

it('keeps each link to its own guest and place', function () {
    $link = extrasLink();
    $other = Guest::factory()->create(['property_id' => $this->property->id]);
    $elsewhere = Amenity::factory()->create(['is_active' => true]);
    $off = Amenity::factory()->create(['property_id' => $this->property->id, 'is_active' => false]);
    $theirs = Order::create(['guest_id' => $other->id, 'property_id' => $this->property->id, 'amenity_id' => $this->extra->id, 'status' => 'pending', 'total' => 2000, 'payment_status' => 'failed']);

    $this->get(str_replace('/extras/'.Guest::firstWhere('first_name', 'Wanjiru')->id, '/extras/'.$other->id, $link))->assertForbidden();
    $this->get(route('portal.extras', $other))->assertForbidden();
    $this->post($link, ['extra' => $elsewhere->id])->assertNotFound();
    $this->post($link, ['extra' => $off->id])->assertNotFound();
    $this->post($link, ['order' => $theirs->id])->assertNotFound();
    $this->travel(8)->days();
    $this->get($link)->assertForbidden()->assertSee('Join the WiFi again');
    expect(Order::count())->toBe(1);
});

it('shows none for a business, on the Free plan or without any set up', function (string $case) {
    match ($case) {
        'business' => $this->host->update(['account_type' => 'business']),
        'free' => Setting::setValue('billing_enabled', 'enabled'),
        'none' => $this->extra->update(['is_active' => false]),
    };
    $answer = joinWifi(['url' => 'http://example.com']);
    $case === 'business' ? $answer->assertRedirect(route('venue.show', $this->property)) : $answer->assertRedirect('http://example.com');
})->with(['business', 'free', 'none']);

it('stops a guest who keeps sending prompts', function () {
    mpesaOn();
    $link = URL::temporarySignedRoute('portal.extras', now()->addDay(), Guest::factory()->create(['property_id' => $this->property->id]));
    foreach (range(1, 5) as $i) {
        $this->post($link, ['extra' => $this->extra->id, 'phone' => '722000111'])->assertStatus(303);
    }
    $this->post($link, ['extra' => $this->extra->id, 'phone' => '722000111'])->assertStatus(429);
});
