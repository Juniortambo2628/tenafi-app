<?php

namespace App\Services;

use App\Models\LandingMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaUploadService
{
    private const MAX_IMAGE_SIZE = 20 * 1024 * 1024; // 20MB

    private const MAX_VIDEO_SIZE = 20 * 1024 * 1024; // 20MB

    /** Photos smaller than this are served as they are (bytes). */
    private const LIGHT_ENOUGH = 200 * 1024;

    /** Bigger photos (16 megapixels) would need more memory than a web request has. */
    private const MAX_PIXELS = 16_000_000;

    private const VIDEO_MAX_WIDTH = 1920;

    private const VIDEO_MAX_HEIGHT = 1080;

    private const ALLOWED_IMAGE_TYPES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml',
    ];

    private const ALLOWED_VIDEO_TYPES = [
        'video/mp4', 'video/webm', 'video/quicktime', 'video/x-msavi',
    ];

    public function upload(UploadedFile $file, string $directory = 'landing', ?int $sectionId = null, ?string $mediaKey = null): LandingMedia
    {
        $mimeType = $file->getMimeType();

        if (in_array($mimeType, self::ALLOWED_IMAGE_TYPES)) {
            return $this->uploadImage($file, $directory, $sectionId, $mediaKey);
        }

        if (in_array($mimeType, self::ALLOWED_VIDEO_TYPES)) {
            return $this->uploadVideo($file, $directory, $sectionId, $mediaKey);
        }

        throw new \InvalidArgumentException("Unsupported file type: {$mimeType}");
    }

    private function uploadImage(UploadedFile $file, string $directory, ?int $sectionId = null, ?string $mediaKey = null): LandingMedia
    {
        if ($file->getSize() > self::MAX_IMAGE_SIZE) {
            throw new \InvalidArgumentException('Image exceeds 20MB limit.');
        }

        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $timestamp = time();

        $originalPath = $file->storeAs(
            "{$directory}/originals",
            "{$originalName}_{$timestamp}.".$file->getClientOriginalExtension(),
            'public'
        );

        $width = null;
        $height = null;
        $fullPath = Storage::disk('public')->path($originalPath);
        $dims = @getimagesize($fullPath);
        if ($dims) {
            $width = $dims[0];
            $height = $dims[1];
        }

        return LandingMedia::create([
            'section_id' => $sectionId,
            'media_key' => $mediaKey,
            'original_path' => '/storage/'.$originalPath,
            'optimized_path' => $this->lighterCopy('/storage/'.$originalPath),
            'thumbnail_path' => null,
            'mime_type' => $file->getMimeType(),
            'file_size' => Storage::disk('public')->size($originalPath),
            'width' => $width,
            'height' => $height,
        ]);
    }

    /**
     * A WebP copy of an uploaded photo, at most 1920 pixels wide, for the pages
     * to show: a 2 MB PNG comes to about 150 KB. The original stays as uploaded.
     * Null when there's nothing to gain, or the photo can't be read: the pages
     * then show the original.
     */
    public function lighterCopy(string $path): ?string
    {
        $disk = Storage::disk('public');
        $file = Str::after($path, '/storage/');
        if (! str_starts_with($path, '/storage/') || ! $disk->exists($file) || $disk->size($file) < self::LIGHT_ENOUGH) {
            return null;
        }

        $info = @getimagesize($disk->path($file));
        if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        $image = @imagecreatefromstring($disk->get($file));
        if (! $image) {
            return null;
        }
        imagepalettetotruecolor($image);

        // Phone photos are often stored on their side with a note of which way is up; WebP drops the note.
        if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($disk->path($file))['Orientation'] ?? 1] ?? 0;
            $image = $turn ? imagerotate($image, $turn, 0) : $image;
        }
        if (imagesx($image) > self::VIDEO_MAX_WIDTH) {
            $image = imagescale($image, self::VIDEO_MAX_WIDTH, -1, IMG_BICUBIC);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        imagewebp($image, null, 82);
        $webp = (string) ob_get_clean();
        if ($webp === '' || strlen($webp) >= $disk->size($file)) {
            return null;
        }

        $lighter = Str::beforeLast(str_replace('/originals/', '/optimized/', $file), '.').'.webp';
        if ($lighter === $file || ! $disk->put($lighter, $webp)) {
            return null;
        }

        return '/storage/'.$lighter;
    }

    private function uploadVideo(UploadedFile $file, string $directory, ?int $sectionId = null, ?string $mediaKey = null): LandingMedia
    {
        if ($file->getSize() > self::MAX_VIDEO_SIZE) {
            throw new \InvalidArgumentException('Video exceeds 20MB limit.');
        }

        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $timestamp = time();

        $originalPath = $file->storeAs(
            "{$directory}/videos",
            "{$originalName}_{$timestamp}.".$file->getClientOriginalExtension(),
            'public'
        );

        $width = null;
        $height = null;
        $duration = null;

        $ffprobePath = $this->findFfmpegBinary('ffprobe');
        if ($ffprobePath) {
            $cmd = sprintf(
                '%s -v error -select_streams v:0 -show_entries stream=width,height,duration -of csv=p=0 "%s"',
                $ffprobePath,
                Storage::disk('public')->path($originalPath)
            );
            $output = @\shell_exec($cmd);
            if ($output) {
                $parts = array_map('trim', explode(',', trim($output)));
                if (count($parts) >= 2) {
                    $width = (int) $parts[0];
                    $height = (int) $parts[1];
                    $duration = isset($parts[2]) ? (int) floatval($parts[2]) : null;
                }
            }

            $ffmpegPath = $this->findFfmpegBinary('ffmpeg');
            if ($ffmpegPath) {
                $compressedName = "{$originalName}_{$timestamp}_compressed.mp4";
                $compressedPath = "{$directory}/videos/compressed/{$compressedName}";

                Storage::disk('public')->makeDirectory("{$directory}/videos/compressed");

                $cmd = sprintf(
                    '%s -i "%s" -vf "scale=min(%d,iw):min(%d,ih)" -c:v libx264 -crf 28 -preset fast -c:a aac -b:a 128k -y "%s"',
                    $ffmpegPath,
                    Storage::disk('public')->path($originalPath),
                    self::VIDEO_MAX_WIDTH,
                    self::VIDEO_MAX_HEIGHT,
                    Storage::disk('public')->path($compressedPath)
                );
                @\shell_exec($cmd);

                if (Storage::disk('public')->exists($compressedPath)) {
                    $originalPath = $compressedPath;
                }
            }
        }

        return LandingMedia::create([
            'section_id' => $sectionId,
            'media_key' => $mediaKey,
            'original_path' => '/storage/'.$originalPath,
            'optimized_path' => null,
            'thumbnail_path' => null,
            'mime_type' => $file->getMimeType(),
            'file_size' => Storage::disk('public')->size($originalPath),
            'width' => $width,
            'height' => $height,
            'duration' => $duration,
        ]);
    }

    /**
     * Take a picture off its section, and its files off the server once the
     * change is saved. A file another section still shows is kept: the v2 pages
     * start with the live pages' pictures (App\Services\Cms\V2Pages), and one
     * picked from the library is shared. So are the pictures that ship with the
     * app (/legacy, /brand), which are not uploads.
     */
    public function delete(LandingMedia $media): void
    {
        $files = array_filter(
            [$media->original_path, $media->optimized_path, $media->thumbnail_path],
            fn (?string $path) => $path && str_starts_with($path, '/storage/'),
        );

        $media->delete();

        DB::afterCommit(function () use ($files) {
            foreach ($files as $path) {
                $shown = LandingMedia::where('original_path', $path)
                    ->orWhere('optimized_path', $path)->orWhere('thumbnail_path', $path)->exists();
                if (! $shown) {
                    Storage::disk('public')->delete(Str::after($path, '/storage/'));
                }
            }
        });
    }

    private function findFfmpegBinary(string $binary): ?string
    {
        if (! function_exists('shell_exec')) {
            return null;
        }

        $paths = [
            "/usr/bin/{$binary}",
            "/usr/local/bin/{$binary}",
            "C:\\ffmpeg\\{$binary}.exe",
        ];

        foreach ($paths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        $output = @\shell_exec("where {$binary} 2>nul") ?: @\shell_exec("which {$binary} 2>/dev/null");
        if ($output) {
            return trim(explode("\n", $output)[0]);
        }

        return null;
    }

    public static function getAllowedTypes(): array
    {
        return array_merge(self::ALLOWED_IMAGE_TYPES, self::ALLOWED_VIDEO_TYPES);
    }

    public static function getMaxFileSize(): int
    {
        return max(self::MAX_IMAGE_SIZE, self::MAX_VIDEO_SIZE);
    }
}
