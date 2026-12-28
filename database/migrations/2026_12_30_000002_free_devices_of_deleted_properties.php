<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Devices still tied to a property deleted earlier, so they can be registered again. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('access_points')->whereIn('property_id', DB::table('properties')->whereNotNull('deleted_at')->select('id'))->delete();
    }

    public function down(): void {}
};
