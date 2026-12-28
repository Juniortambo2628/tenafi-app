<?php

namespace App\Console\Commands;

use App\Models\LandingContent;
use App\Models\LandingPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Makes the public pages say what TenaFi does today, on every page and its v2
 * copy: what the monthly report holds, which plan it starts on, which offers
 * go out, and how soon a place is live. Only the phrases below change; the
 * rest of an admin's wording stays. Who keeps the device is not touched.
 *
 *   --dry-run   lists every change and stops.
 *   (no flag)   saves a backup, then applies.
 *   --restore=  puts a backup back.
 */
class TrueWordingCommand extends Command
{
    protected $signature = 'tenafi:true-wording {--dry-run : Show the changes without saving anything} {--restore= : Restore a backup file from storage/app/cms-backups}';

    protected $description = 'Make the public pages say what TenaFi does today (with --dry-run and a backup first)';

    /** What a page says => what it says instead. Spaces and apostrophes match however they were typed. */
    public const PHRASES = [
        // The example reports: only figures the report has.
        "row: Nights booked direct | 5\nrow: OTA fees saved | KES 9,300" => "row: Returning guests | 5\nrow: Campaign messages sent | 64",
        "score: 4.5\nrow: Customers added to your list | 212" => 'row: Customers added to your list | 212',
        "row: New Google reviews | 12\nrow: Return visits from offers | 31" => "row: Review links opened | 41\nrow: Returning customers | 31",
        // What is said about them.
        'See your direct booking growth, every month.' => 'See your guest list grow, every month.',
        'See your Google review growth, every month.' => 'See your customer list grow, every month.',
        'marketing campaigns, direct booking enquiries, repeat stays and potential Airbnb commissions saved.' => 'campaign messages, review requests, returning guests and upsells.',
        'helps you measure progress towards higher occupancy and more direct bookings.' => 'shows how your list is growing and who is coming back.',
        'Google review requests, new reviews and customer engagement in one monthly report.' => 'review requests, review links opened and returning customers in one monthly report.',
        'See what\'s working and how your business is growing throughout your 12-month programme.' => 'See how your list is growing and who is coming back.',
        'Guest relationships, direct bookings and campaign performance, all in one place.' => 'New and returning guests, review requests, campaigns and upsells, all in one place.',
        'Google reviews, customer engagement and campaign results in one place.' => 'New and returning customers, review requests and campaigns in one place.',
        'plus a report on new reviews and return visits.' => 'plus a report on review requests and return visits.',
        'A monthly report on reviews and return visits' => 'A monthly report on review requests and return visits',
        'marketing campaigns, direct booking enquiries and repeat reservations.' => 'marketing campaigns, returning guests and upsells.',
        'review invitations, new reviews and campaign activity.' => 'review invitations, returning customers and campaign activity.',
        // The report starts on Starter.
        'review requests, monthly email campaigns and a report.' => 'review requests and monthly email campaigns. The monthly report starts on Starter.',
        // Offers that go out today.
        'Birthday and anniversary offers' => 'Birthday offers',
        'Birthday and loyalty offers' => 'Birthday offers',
        'We miss you · after 30 days' => 'We miss you · after 60 days',
        // One answer to "how soon?", and no 12-month programme.
        'Live in 3 days.' => 'Live within 7 days.',
        'Why 12 months?' => 'Why give it 6 to 12 months?',
    ];

    public function handle(): int
    {
        if ($file = $this->option('restore')) {
            return $this->restore($file);
        }

        $changes = [];
        foreach (LandingContent::with('section.page')->get() as $row) {
            $new = self::reword((string) $row->value);
            if ($new !== (string) $row->value) {
                $changes[] = ['id' => $row->id, 'old' => $row->value, 'new' => $new];
                $this->line("<comment>[{$row->section?->page?->slug}/{$row->section?->section_key}]</comment> {$row->content_key}");
                [$old, $now] = $this->around((string) $row->value, $new);
                $this->line('  - '.$old);
                $this->line('  + '.$now);
            }
        }

        $this->newLine();
        if (! $changes) {
            $this->info('Nothing to change: the public pages already have the new wording.');

            return self::SUCCESS;
        }
        $this->info(count($changes).' field(s) to change.');
        if ($this->option('dry-run')) {
            $this->warn('Dry run: nothing was saved. Run without --dry-run to back up and apply.');

            return self::SUCCESS;
        }

        $backup = 'cms-backups/true-wording-'.now()->format('Ymd-His').'.json';
        $saved = Storage::disk('local')->put($backup, json_encode([
            'contents' => array_map(fn ($c) => ['id' => $c['id'], 'value' => $c['old']], $changes),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if (! $saved) {
            $this->error('The backup could not be saved, so nothing was changed.');

            return self::FAILURE;
        }
        $this->info("Backup saved: storage/app/{$backup}");

        $this->save(array_map(fn ($c) => ['id' => $c['id'], 'value' => $c['new']], $changes));
        $this->info('Applied. To undo: php artisan tenafi:true-wording --restore='.basename($backup));

        return self::SUCCESS;
    }

    public static function reword(string $value): string
    {
        foreach (self::PHRASES as $old => $new) {
            $pattern = preg_replace(
                ['/\n/', '/ /', "/'/"],
                ['\\s*\\n', '(?:&nbsp;|[ \\x{00A0}])+', "(?:'|’|&#0?39;|&rsquo;)"],
                preg_quote($old, '/'),
            );
            $value = preg_replace_callback("/{$pattern}/u", fn () => $new, $value) ?? $value;
        }

        return $value;
    }

    /** The part that differs, with a few words either side. */
    private function around(string $old, string $new): array
    {
        $plain = fn (string $v) => str_replace(["\r", "\n", '&nbsp;', "\u{00A0}"], ['', ' / ', ' ', ' '], strip_tags($v));
        [$old, $new] = [$plain($old), $plain($new)];
        for ($same = 0; $same < min(mb_strlen($old), mb_strlen($new)) && mb_substr($old, $same, 1) === mb_substr($new, $same, 1); $same++);
        $from = max(0, $same - 40);

        return array_map(fn ($v) => ($from ? '…' : '').Str::limit(mb_substr($v, $from), 170, '…'), [$old, $new]);
    }

    private function restore(string $file): int
    {
        $path = 'cms-backups/'.basename($file);
        if (! Storage::disk('local')->exists($path)) {
            $this->error("No backup at storage/app/{$path}");

            return self::FAILURE;
        }
        $this->save(json_decode(Storage::disk('local')->get($path), true)['contents'] ?? []);
        $this->info("Restored storage/app/{$path}.");

        return self::SUCCESS;
    }

    /** @param  list<array{id: int, value: string|null}>  $rows */
    private function save(array $rows): void
    {
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                LandingContent::whereKey($row['id'])->update(['value' => $row['value']]);
            }
        });
        LandingPage::clearCache();
    }
}
