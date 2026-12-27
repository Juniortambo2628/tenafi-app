<?php

use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Support\Facades\Route;

it('saves how someone wants to be notified', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('profile.notifications.update'), ['preferences' => [
        ['category' => 'system', 'email_enabled' => false, 'dashboard_enabled' => true],
    ]])->assertRedirect()->assertSessionHasNoErrors();

    $saved = NotificationPreference::where('user_id', $user->id)->sole();
    expect($saved->email_enabled)->toBeFalse()->and($saved->dashboard_enabled)->toBeTrue();
});

// Notification preferences were posted to a route that only takes PUT, so nothing was ever saved.
it('saves every page with a method its route takes', function () {
    $wrong = [];
    $checked = 0;
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('js')));
    foreach ($files as $file) {
        if (! preg_match('/\.jsx?$/', $file->getFilename())) {
            continue;
        }
        $code = file_get_contents($file->getPathname());
        // A form that carries files is posted, and says its real method inside.
        $spoofs = preg_match('/_method: [\'"](\w+)/', $code, $m) ? strtoupper($m[1]) : null;
        preg_match_all('/(?<!\w)(post|put|patch|delete)\(\s*route\(\s*\'([^\']+)\'/', $code, $calls, PREG_SET_ORDER);
        preg_match_all('/method="(post|put|patch|delete)"\s+action=\{route\(\'([^\']+)\'/', $code, $forms, PREG_SET_ORDER);
        foreach ([...$calls, ...$forms] as [, $method, $name]) {
            $checked++;
            $route = Route::getRoutes()->getByName($name);
            $takes = $route ? collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => $r->uri() === $route->uri())->flatMap(fn ($r) => $r->methods())->all() : [];
            if (! in_array(strtoupper($method), $takes, true) && ! ($method === 'post' && $spoofs && in_array($spoofs, $takes, true))) {
                $wrong[] = $file->getFilename().": {$method} {$name}";
            }
        }
    }

    expect($checked)->toBeGreaterThan(50)->and($wrong)->toBe([]);
});
