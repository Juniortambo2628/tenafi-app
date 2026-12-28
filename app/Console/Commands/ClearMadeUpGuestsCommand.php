<?php

namespace App\Console\Commands;

use App\Models\Guest;
use App\Models\Property;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * The old hourly booking sync saved an empty guest called "Guest" each time it
 * ran. This counts them and, with --remove, deletes them for good, then shows
 * properties no real booking has reached as "pending", not "connected".
 */
class ClearMadeUpGuestsCommand extends Command
{
    protected $signature = 'tenafi:clear-made-up-guests {--remove : Delete them. Without this, only the counts are shown.}';

    protected $description = 'Find (and remove) the empty "Guest" records the old booking sync made';

    private const PROVIDERS = ['Beds24', 'Cloudbeds', 'Hostaway'];

    public function handle(): int
    {
        $remove = (bool) $this->option('remove');
        $ids = $this->madeUp()->pluck('id');

        $waiting = Property::whereNotNull('pms_integration_type')
            ->where('pms_connection_status', 'connected')
            ->whereDoesntHave('guests', fn (Builder $guests) => $guests
                ->whereIn('source', self::PROVIDERS)
                ->whereNotIn('id', $ids));

        $this->line("Made-up guests: {$ids->count()}");
        $this->line('Properties shown as connected with no real booking: '.$waiting->count());

        if (! $remove) {
            $this->info('Nothing changed. Run it again with --remove to clear these.');

            return self::SUCCESS;
        }

        $waiting->get()->each->update(['pms_connection_status' => 'pending', 'pms_last_sync_at' => null]);
        $ids->chunk(500)->each(fn ($some) => Guest::withTrashed()->whereIn('id', $some)->forceDelete());
        $this->info('Done.');

        return self::SUCCESS;
    }

    /** Only records with nothing in them: no contact, no dates, no visit, no order, no account, no message. */
    private function madeUp(): Builder
    {
        return Guest::withTrashed()
            ->whereIn('source', self::PROVIDERS)
            ->where('first_name', 'Guest')
            ->where(fn (Builder $q) => $q->whereNull('last_name')->orWhere('last_name', ''))
            ->whereNull('email')->whereNull('phone')
            ->whereNull('check_in')->whereNull('check_out')
            ->whereNull('user_id')->whereNull('last_connected')->whereNull('consented_at')
            ->whereDoesntHave('orders')->whereDoesntHave('campaignRecipients')->whereDoesntHave('events');
    }
}
