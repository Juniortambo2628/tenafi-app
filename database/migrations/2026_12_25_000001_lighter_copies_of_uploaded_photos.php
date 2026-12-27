<?php

use App\Models\LandingMedia;
use App\Models\LandingPage;
use App\Services\MediaUploadService;
use Illuminate\Database\Migrations\Migration;

/**
 * The website's uploaded photos were served as uploaded, up to 2 MB each. New
 * uploads get a lighter copy (MediaUploadService::lighterCopy); this makes one
 * for the photos already there. The originals stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        $service = app(MediaUploadService::class);
        $made = [];

        LandingMedia::query()->whereNull('optimized_path')->where('original_path', 'like', '/storage/%')
            ->eachById(function (LandingMedia $media) use ($service, &$made) {
                $path = $media->original_path;
                $made[$path] ??= rescue(fn () => $service->lighterCopy($path)) ?? false;
                if ($made[$path]) {
                    $media->update(['optimized_path' => $made[$path]]);
                }
            });

        LandingPage::clearCache();
    }

    public function down(): void
    {
        LandingMedia::query()->where('optimized_path', 'like', '/storage/%/optimized/%')->update(['optimized_path' => null]);
        LandingPage::clearCache();
    }
};
