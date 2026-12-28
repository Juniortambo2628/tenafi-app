<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Okjt\Kit\Backups\BackupService;

/** TenaFi's nightly backups: the kit's, readable by the server's own user only. */
class Backups extends BackupService
{
    public function create(?string $label = 'manual', bool $includeUploads = false): array
    {
        $backup = parent::create($label, $includeUploads);
        chmod($this->path($backup['name']), 0600);

        return $backup;
    }

    /**
     * Restores into a throwaway database. That runs every migration, and some
     * read and write settings, which are cached: the site's own cache is set
     * aside meanwhile, or it would serve the throwaway settings.
     */
    public function verify(string $name): array
    {
        $before = config('cache.default');
        config(['cache.stores.backup-check' => ['driver' => 'array'], 'cache.default' => 'backup-check']);
        try {
            return parent::verify($name);
        } finally {
            Cache::store('backup-check')->flush();
            Cache::forgetDriver('backup-check');
            config(['cache.default' => $before]);
        }
    }

    /** When the last nightly backup was made. */
    public function lastNightly(): ?Carbon
    {
        $last = collect($this->list())->firstWhere('label', 'scheduled');

        return $last ? Carbon::parse($last['created_at']) : null;
    }
}
