<?php

use App\Models\Notification;
use App\Models\Order;
use App\Models\Property;
use App\Models\User;
use App\Services\NotificationService;

function notifyHost(User $user, array $with = []): Notification
{
    return Notification::factory()->create(['user_id' => $user->id, 'type' => 'system_alert', 'is_read' => false, ...$with]);
}

it('lists only your own notifications, newest first', function () {
    $user = User::factory()->create(['role' => 'host']);
    notifyHost(User::factory()->create());
    notifyHost($user, ['title' => 'Older', 'created_at' => now()->subHour()]);
    notifyHost($user, ['title' => 'Newer', 'message' => 'What happened']);

    $this->actingAs($user)->getJson('/notifications')->assertOk()->assertJsonCount(2)
        ->assertJsonPath('0.title', 'Newer')->assertJsonPath('0.message', 'What happened')
        ->assertJsonPath('0.read_at', null)->assertJsonPath('0.link', null);
});

it('marks one read, and never someone else\'s', function () {
    $user = User::factory()->create();
    $mine = notifyHost($user);
    $other = notifyHost($user);
    $theirs = notifyHost(User::factory()->create());

    $this->actingAs($user)->postJson("/notifications/{$mine->id}/read")->assertNoContent();
    $this->actingAs($user)->postJson("/notifications/{$theirs->id}/read")->assertNotFound();

    expect($mine->fresh()->is_read)->toBeTrue()
        ->and($other->fresh()->is_read)->toBeFalse()
        ->and($theirs->fresh()->is_read)->toBeFalse();
});

it('marks all of yours read, and nobody else\'s', function () {
    $user = User::factory()->create();
    notifyHost($user);
    notifyHost($user);
    $theirs = notifyHost(User::factory()->create());

    $this->actingAs($user)->postJson('/notifications/mark-read')->assertNoContent();

    expect(Notification::where('user_id', $user->id)->where('is_read', false)->count())->toBe(0)
        ->and($theirs->fresh()->is_read)->toBeFalse();
});

it('opens the order or property it is about, while that is still yours', function () {
    $host = User::factory()->create(['role' => 'host']);
    $property = Property::factory()->create(['user_id' => $host->id]);
    $order = Order::factory()->create(['property_id' => $property->id]);
    $elsewhere = Property::factory()->create();

    $paid = NotificationService::propertyAlert($property, 'order_placed', 'Order paid', 'Paid', ['order_id' => $order->id]);
    $offline = NotificationService::propertyAlert($property, 'outage_alert', 'WiFi is offline', 'Offline');
    $gone = notifyHost($host, ['data' => ['property_id' => $elsewhere->id]]);

    expect($paid->linkFor($host))->toBe("/host/orders/{$order->id}")
        ->and($offline->linkFor($host))->toBe("/host/properties/{$property->id}")
        ->and($gone->linkFor($host))->toBeNull();
    $this->actingAs($host)->get($paid->linkFor($host))->assertOk();
});

it('takes an admin to the sign-ups', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    expect(notifyHost($admin, ['type' => 'signup_received'])->linkFor($admin))->toBe('/admin/registrations')
        ->and(notifyHost($admin)->linkFor($admin))->toBeNull();
});

it('asks you to sign in first', function () {
    $this->getJson('/notifications')->assertUnauthorized();
    $this->postJson('/notifications/mark-read')->assertUnauthorized();
});
