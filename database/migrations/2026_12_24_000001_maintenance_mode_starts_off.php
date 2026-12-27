<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * The Maintenance Mode switch did nothing until now, so it may have been left
 * on. Turn it off once, so that the release that makes it work can't close
 * the site by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Setting::query()->where('key', 'maintenance_mode')->update(['value' => '0']);
        Cache::forget('app_settings');
    }

    public function down(): void {}
};
