<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Send times were saved as if picked in UTC, three hours late in Kenya.
 * Campaigns still to go out move to the time their host picked.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move(-3);
    }

    public function down(): void
    {
        $this->move(3);
    }

    private function move(int $hours): void
    {
        DB::table('campaigns')->whereNotNull('scheduled_at')->whereNull('sent_at')->orderBy('id')
            ->each(fn ($c) => DB::table('campaigns')->where('id', $c->id)
                ->update(['scheduled_at' => Carbon::parse($c->scheduled_at)->addHours($hours)]));
    }
};
