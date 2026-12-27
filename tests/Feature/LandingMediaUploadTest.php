<?php

use App\Models\LandingMedia;
use App\Models\LandingSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function heroSection(): LandingSection
{
    return LandingSection::whereHas('page', fn ($q) => $q->where('slug', 'home'))->where('section_key', 'hero')->firstOrFail();
}

function uploadHeroPhoto(UploadedFile $file)
{
    return test()->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.landing.media.upload', heroSection()), ['media_key' => 'main_image', 'file' => $file]);
}

it('replaces a photo: one upload per slot, and the website shows the new one', function () {
    Storage::fake('public');

    uploadHeroPhoto(UploadedFile::fake()->image('first.jpg', 1200, 800))->assertOk();
    uploadHeroPhoto(UploadedFile::fake()->image('second.jpg', 1200, 800))->assertOk();

    $slot = LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->get();
    expect($slot)->toHaveCount(1)
        ->and($slot->first()->original_path)->toContain('second_');

    $this->get('/')->assertInertia(fn ($page) => $page->where('sections', fn ($sections) => str_contains(
        (string) (collect($sections)->firstWhere('section_key', 'hero')['media']['main_image'] ?? ''), 'second_'
    )));
});

it('keeps the current photo when an upload fails', function () {
    Storage::fake('public');
    uploadHeroPhoto(UploadedFile::fake()->image('current.jpg', 1200, 800))->assertOk();

    // Not an image or video: the upload service refuses it.
    uploadHeroPhoto(UploadedFile::fake()->create('notes.txt', 4, 'text/plain'))->assertStatus(500)->assertJsonPath('error', fn ($e) => str_contains($e, 'Unsupported file type'));

    expect(LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->value('original_path'))
        ->toContain('current_');
});

/** A photo with detail in it, so it's a real size. */
function detailedPhoto(string $name, int $width, int $height): UploadedFile
{
    $image = imagecreatetruecolor($width, $height);
    for ($x = 0; $x < $width; $x += 4) {
        for ($y = 0; $y < $height; $y += 4) {
            imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, imagecolorallocate($image, ($x * 7 + $y) % 256, ($y * 5) % 256, ($x + $y * 3) % 256));
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'photo').'.png';
    imagepng($image, $path, 0);

    return new UploadedFile($path, $name, 'image/png', null, true);
}

it('shows visitors a lighter copy of a large photo, and keeps the original', function () {
    Storage::fake('public');
    uploadHeroPhoto(detailedPhoto('beach house.png', 2400, 1200))->assertOk();

    $media = LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->sole();
    $lighter = str_replace('/storage/', '', $media->optimized_path);
    expect($media->original_path)->toEndWith('.png')
        ->and($media->optimized_path)->toEndWith('.webp')
        ->and(Storage::disk('public')->size($lighter))->toBeLessThan($media->file_size / 2)
        ->and(getimagesize(Storage::disk('public')->path($lighter))[0])->toBe(1920)
        ->and(Storage::disk('public')->exists(str_replace('/storage/', '', $media->original_path)))->toBeTrue();

    $this->get('/')->assertInertia(fn ($page) => $page->where('sections', fn ($sections) => collect($sections)->firstWhere('section_key', 'hero')['media']['main_image'] === $media->optimized_path));
});

it('leaves a small photo as it is', function () {
    Storage::fake('public');
    uploadHeroPhoto(UploadedFile::fake()->image('small.png', 600, 400))->assertOk();

    expect(LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->value('optimized_path'))->toBeNull();
});

it('makes lighter copies of every photo uploaded before', function () {
    Storage::fake('public');
    $section = heroSection();
    foreach (['main_image', 'second_image', 'third_image'] as $key) {
        Storage::disk('public')->putFileAs('landing/originals', detailedPhoto("$key.png", 800, 600), "$key.png");
        LandingMedia::updateOrCreate(['section_id' => $section->id, 'media_key' => $key], ['original_path' => "/storage/landing/originals/$key.png", 'optimized_path' => null, 'mime_type' => 'image/png', 'file_size' => 1]);
    }

    (require database_path('migrations/2026_12_25_000001_lighter_copies_of_uploaded_photos.php'))->up();

    foreach (['main_image', 'second_image', 'third_image'] as $key) {
        expect($section->media()->where('media_key', $key)->value('optimized_path'))->toBe("/storage/landing/optimized/$key.webp");
    }
});

/** The files behind a slot, as the public disk knows them. */
function slotFiles(LandingMedia $media): array
{
    return array_map(fn ($path) => str_replace('/storage/', '', $path), array_values(array_filter([$media->original_path, $media->optimized_path])));
}

it('takes a deleted photo and its lighter copy off the server', function () {
    Storage::fake('public');
    uploadHeroPhoto(detailedPhoto('old-room.png', 800, 600))->assertOk();
    $media = LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->sole();
    $files = slotFiles($media);
    expect($files)->toHaveCount(2);
    Storage::disk('public')->assertExists($files);

    $this->delete(route('admin.landing.media.destroy', $media));

    Storage::disk('public')->assertMissing($files);
});

it('takes a replaced photo off the server, and keeps the new one', function () {
    Storage::fake('public');
    uploadHeroPhoto(UploadedFile::fake()->image('first.jpg', 600, 400))->assertOk();
    $slot = fn () => LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->sole();
    $old = slotFiles($slot());

    uploadHeroPhoto(UploadedFile::fake()->image('second.jpg', 600, 400))->assertOk();

    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists(slotFiles($slot()));
});

it('keeps a photo another section still shows', function () {
    Storage::fake('public');
    uploadHeroPhoto(UploadedFile::fake()->image('shared.jpg', 600, 400))->assertOk();
    $media = LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->sole();
    $other = LandingMedia::create(['section_id' => heroSection()->id, 'media_key' => 'another_slot'] + $media->only(['original_path', 'optimized_path', 'mime_type', 'file_size']));

    $this->delete(route('admin.landing.media.destroy', $media));
    Storage::disk('public')->assertExists(slotFiles($other));

    $this->delete(route('admin.landing.media.destroy', $other));
    Storage::disk('public')->assertMissing(slotFiles($other));
});

it('keeps the photo when the one picked from the library is already there', function () {
    Storage::fake('public');
    uploadHeroPhoto(UploadedFile::fake()->image('same.jpg', 600, 400))->assertOk();
    $media = LandingMedia::where('section_id', heroSection()->id)->where('media_key', 'main_image')->sole();

    $this->postJson(route('admin.landing.media.assign', heroSection()), ['media_id' => $media->id, 'media_key' => 'main_image'])->assertOk();

    Storage::disk('public')->assertExists(slotFiles($media));
});
