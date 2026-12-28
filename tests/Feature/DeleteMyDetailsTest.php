<?php

use App\Mail\DeleteDetailsMail;
use App\Models\Amenity;
use App\Models\ErasureRequest;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Otp;
use App\Models\Property;
use App\Models\Registration;
use App\Models\StaffConnection;
use App\Models\User;
use App\Models\VisitorVisit;
use App\Models\WifiEvent;
use App\Services\SystemHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
 * "Delete my details": anyone asks at /delete-my-details, shows the email is
 * theirs, and an admin deletes after seeing what would go. All people here are
 * invented.
 */

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.com']);
    $this->host = User::factory()->host()->create();
    $this->place = Property::factory()->create(['user_id' => $this->host->id]);
    $this->other = Property::factory()->create();
});

function askToDelete(array $with = [])
{
    return test()->postJson('/api/delete-my-details', $with + ['name' => 'Wanjiru Mwangi', 'email' => 'wanjiru@example.com', 'website' => '']);
}

function deleteRequest(array $with = [], bool $confirmed = true): ErasureRequest
{
    $request = ErasureRequest::create($with + ['name' => 'Wanjiru Mwangi', 'email' => 'wanjiru@example.com']);
    $request->forceFill(['confirmed_at' => $confirmed ? now() : null])->save();

    return $request;
}

function deleteNow(ErasureRequest $request, array $with = [])
{
    return test()->actingAs(test()->admin)->post(route('admin.delete-requests.erase', $request), $with);
}

it('has a page anyone can open, linked from the site and the privacy page', function () {
    $this->get('/delete-my-details')->assertOk()->assertInertia(fn ($page) => $page->component('Public/DeleteMyDetails')->where('confirm', null)->where('days', 14));
    $this->get('/sitemap.xml')->assertSee(url('/delete-my-details'), false);
});

it('asks by email whether it is them, and only the button confirms', function () {
    askToDelete(['email' => ' Wanjiru@Example.com '])->assertCreated()->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Check your email'));

    $request = ErasureRequest::sole();
    expect($request->email)->toBe('wanjiru@example.com')->and($request->confirmed_at)->toBeNull()
        ->and($request->due_at->isSameDay(now()->addDays(14)))->toBeTrue();

    $link = null;
    Mail::assertSent(DeleteDetailsMail::class, function ($mail) use (&$link) {
        $link = $mail->button['url'];

        return $mail->hasTo('wanjiru@example.com');
    });
    // Opening the link (as email scanners do) changes nothing.
    $this->get($link)->assertOk()->assertInertia(fn ($page) => $page->where('confirm.done', false));
    expect($request->fresh()->confirmed_at)->toBeNull();

    $this->post($link)->assertRedirect($link);
    expect($request->fresh()->confirmed_at)->not->toBeNull();
    $this->get($link)->assertInertia(fn ($page) => $page->where('confirm.done', true));

    $this->get("/delete-my-details/{$request->id}")->assertForbidden();
    $this->post("/delete-my-details/{$request->id}")->assertForbidden();
});

it('tells admins there is a request, without saying whose', function () {
    askToDelete();
    $told = Notification::where('user_id', $this->admin->id)->sole();
    expect($told->message)->toContain('/admin/delete-requests')->not->toContain('Wanjiru')->not->toContain('wanjiru');
});

it('gives the same answer to someone it knows and someone it doesn’t', function () {
    Guest::factory()->create(['email' => 'wanjiru@example.com']);
    expect(askToDelete()->json('message'))->toBe(askToDelete(['email' => 'nobody@example.com'])->json('message'));
});

it('keeps one request for the same person, and one email an hour', function () {
    askToDelete()->assertCreated();
    askToDelete()->assertCreated();
    expect(ErasureRequest::count())->toBe(1);
    Mail::assertSentCount(1);
});

it('needs an email or a phone that can be called, and turns robots and floods away', function () {
    askToDelete(['email' => ''])->assertJsonValidationErrors(['email', 'phone']);
    askToDelete(['email' => '', 'phone' => '12'])->assertJsonValidationErrors('phone');
    askToDelete(['website' => 'http://spam.example'])->assertCreated();
    expect(ErasureRequest::count())->toBe(0);

    foreach (range(1, 5) as $i) {
        askToDelete(['email' => "n{$i}@example.com"])->assertCreated();
    }
    askToDelete(['email' => 'n6@example.com'])->assertStatus(429);
});

it('deletes one person everywhere, and nobody else', function () {
    $mine = Guest::factory()->create(['property_id' => $this->place->id, 'email' => 'Wanjiru@example.com', 'phone' => null, 'device_mac' => 'AA:BB:CC:00:11:22']);
    $gone = Guest::factory()->create(['property_id' => $this->other->id, 'email' => null, 'phone' => '+254712345678']);
    $gone->delete();
    $hers = Guest::factory()->create(['property_id' => $this->place->id, 'email' => 'someone@example.com', 'phone' => '+254711111111', 'device_mac' => 'aa:bb:cc:00:11:33']);
    // The same last nine digits in another country is someone else.
    $abroad = Guest::factory()->create(['property_id' => $this->place->id, 'email' => 'abroad@example.com', 'phone' => '+44712345678']);

    VisitorVisit::create(['property_id' => $this->place->id, 'name' => 'Wanjiru', 'visiting' => 'Accounts', 'contact' => '0712 345 678', 'arrived_at' => now()]);
    VisitorVisit::create(['property_id' => $this->place->id, 'guest_id' => $mine->id, 'name' => 'Wanjiru', 'visiting' => 'Accounts', 'arrived_at' => now()]);
    $theirVisit = VisitorVisit::create(['property_id' => $this->place->id, 'guest_id' => $hers->id, 'name' => 'Amina', 'visiting' => 'Accounts', 'contact' => '+254711111111', 'arrived_at' => now()]);
    StaffConnection::create(['property_id' => $this->place->id, 'name' => 'Wanjiru', 'identifier' => 'wanjiru@example.com', 'visits' => 1]);
    $signup = Registration::factory()->create(['email' => 'wanjiru@example.com', 'user_id' => null]);
    Notification::create(['user_id' => $this->admin->id, 'type' => 'signup_received', 'title' => 'New', 'message' => 'Wanjiru applied', 'data' => ['registration_id' => $signup->id]]);
    $kept = Notification::create(['user_id' => $this->admin->id, 'type' => 'signup_received', 'title' => 'New', 'message' => 'Amina applied', 'data' => ['registration_id' => $signup->id + 1]]);
    Otp::create(['identifier' => 'wanjiru@example.com', 'code' => '123456', 'purpose' => 'guest_login', 'expires_at' => now()]);
    WifiEvent::record('guest_authorized', 'A device was let online.', ['device' => 'aa:bb:cc:00:11:22']);
    WifiEvent::record('guest_authorized', 'A device was let online.', ['device' => 'aa:bb:cc:00:11:33']);

    $request = deleteRequest(['phone' => '+254712345678']);
    $this->actingAs($this->admin)->getJson(route('admin.delete-requests.preview', $request))->assertOk()
        ->assertJsonPath('goes', ['2 guest records at 2 places', '2 lines in visitor logs', '1 staff WiFi sign-in', '1 sign-up form'])
        ->assertJsonPath('stays', [])->assertJsonPath('waits', null);
    expect(Guest::withTrashed()->count())->toBe(4); // counting deletes nothing

    deleteNow($request, ['checked' => true])->assertSessionHasNoErrors();

    expect(Guest::withTrashed()->pluck('id')->sort()->values()->all())->toBe([$hers->id, $abroad->id])
        ->and(VisitorVisit::pluck('id')->all())->toBe([$theirVisit->id])
        ->and(StaffConnection::count())->toBe(0)->and(Registration::count())->toBe(0)->and(Otp::count())->toBe(0)
        ->and(WifiEvent::count())->toBe(1)
        ->and(Notification::where('type', 'signup_received')->pluck('id')->all())->toBe([$kept->id]);
});

it('keeps what was paid for, without who paid', function () {
    $guest = Guest::factory()->create(['property_id' => $this->place->id, 'email' => 'wanjiru@example.com', 'phone' => '+254712345678', 'notes' => 'Likes tea']);
    $event = Event::create(['user_id' => $this->host->id, 'property_id' => $this->place->id, 'name' => 'Expo', 'starts_on' => now(), 'ends_on' => now()]);
    DB::table('event_guest')->insert(['event_id' => $event->id, 'guest_id' => $guest->id, 'days' => json_encode([now()->toDateString()]), 'answer' => 'Works at a bank', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $order = Order::create([
        'guest_id' => $guest->id, 'property_id' => $this->place->id, 'amenity_id' => Amenity::factory()->create(['property_id' => $this->place->id])->id,
        'status' => 'fulfilled', 'total' => 1500, 'payment_status' => 'pending', 'payer_phone' => '+254712345678', 'mpesa_receipt' => 'QXY1', 'payee_id' => $this->host->id,
    ]);
    $request = deleteRequest();

    $this->actingAs($this->admin)->getJson(route('admin.delete-requests.preview', $request))
        ->assertJsonPath('stays', ['The record of 1 extra they ordered, without their name or number']);

    // Not while the money is on its way.
    deleteNow($request)->assertSessionHasErrors('request');
    expect($request->fresh()->isOpen())->toBeTrue()->and($guest->fresh()->email)->toBe('wanjiru@example.com');

    $order->update(['payment_status' => 'paid', 'paid_at' => now()]);
    deleteNow($request)->assertSessionHasNoErrors();

    $left = Guest::withTrashed()->sole();
    expect($order->fresh()->mpesa_receipt)->toBe('QXY1')->and($order->fresh()->payer_phone)->toBeNull()
        ->and($left->first_name)->toBe('Former guest')->and($left->email)->toBeNull()->and($left->phone)->toBeNull()
        ->and($left->notes)->toBeNull()->and($left->trashed())->toBeTrue()
        ->and(DB::table('event_guest')->value('answer'))->toBeNull()
        ->and($request->fresh()->outcome)->toBe('Deleted: 1 guest record at 1 place. Kept: The record of 1 extra they ordered, without their name or number.');
});

it('closes a guest’s account, and leaves an owner’s for Admin → Users', function () {
    $account = User::factory()->create(['role' => 'guest', 'email' => 'wanjiru@example.com']);
    Guest::factory()->create(['property_id' => $this->place->id, 'email' => 'old@example.com', 'user_id' => $account->id]);
    deleteNow(deleteRequest())->assertSessionHasNoErrors();
    expect(User::withTrashed()->find($account->id))->toBeNull()->and(Guest::withTrashed()->count())->toBe(0);

    $signup = Registration::factory()->create(['email' => $this->host->email, 'user_id' => $this->host->id]);
    $request = deleteRequest(['email' => $this->host->email]);
    deleteNow($request)->assertSessionHasNoErrors();
    expect($this->host->fresh())->not->toBeNull()->and($signup->fresh())->not->toBeNull()
        ->and($request->fresh()->outcome)->toContain('own TenaFi account');
});

it('waits until the email or phone is shown to be theirs', function () {
    $guest = Guest::factory()->create(['email' => 'wanjiru@example.com', 'phone' => '+254712345678']);
    foreach ([deleteRequest(confirmed: false), deleteRequest(['email' => null, 'phone' => '+254712345678']), deleteRequest(['phone' => '+254712345678'])] as $request) {
        deleteNow($request)->assertSessionHasErrors('checked');
    }
    expect($guest->fresh())->not->toBeNull();
});

it('emails them how it ended, and forgets their contact', function () {
    $request = deleteRequest(['phone' => '+254712345678', 'details' => 'The blue house']);
    deleteNow($request, ['checked' => true]);
    Mail::assertSent(DeleteDetailsMail::class, fn ($mail) => $mail->hasTo('wanjiru@example.com') && $mail->heading === 'Your details are deleted');
    expect($request->fresh()->only(['status', 'name', 'email', 'phone', 'details', 'handled_by']))
        ->toBe(['status' => 'done', 'name' => 'W.', 'email' => 'w…@example.com', 'phone' => '…678', 'details' => null, 'handled_by' => $this->admin->id]);
    deleteNow($request->fresh())->assertSessionHasErrors('request');
});

it('declines with a reason they are given', function () {
    $request = deleteRequest();
    $decline = fn ($with) => $this->actingAs($this->admin)->post(route('admin.delete-requests.decline', $request), $with);
    $decline([])->assertSessionHasErrors('reason');
    $decline(['reason' => 'It wasn’t you who asked.'])->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe('declined');
    Mail::assertSent(DeleteDetailsMail::class, fn ($mail) => $mail->lines === ['It wasn’t you who asked.']);
});

it('is for admins only', function () {
    $request = deleteRequest();
    foreach ([null, $this->host] as $user) {
        $user ? $this->actingAs($user) : null;
        foreach (['index', 'preview'] as $page) {
            expect($this->get(route("admin.delete-requests.{$page}", $page === 'preview' ? $request : []))->status())->not->toBe(200);
        }
        $this->post(route('admin.delete-requests.erase', $request), ['checked' => true]);
        $this->post(route('admin.delete-requests.decline', $request), ['reason' => 'x']);
    }
    expect($request->fresh()->isOpen())->toBeTrue();
    $this->actingAs($this->admin)->get(route('admin.delete-requests.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/DeleteRequests/Index')->where('requests.0.unproven', []));
});

it('is in the morning notice when one is nearly due, and when one is late', function () {
    $status = fn () => collect(app(SystemHealth::class)->checks())->firstWhere('name', 'delete-requests')['status'];
    expect($status())->toBe('ok');
    $request = deleteRequest();
    expect($status())->toBe('ok');
    $this->travel(12)->days();
    expect($status())->toBe('warning');
    $this->travel(3)->days();
    expect($status())->toBe('error');
    deleteNow($request);
    expect($status())->toBe('ok');
});
