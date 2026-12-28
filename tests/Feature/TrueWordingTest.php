<?php

use App\Console\Commands\TrueWordingCommand;
use App\Models\LandingContent;
use App\Models\LandingPage;
use Illuminate\Support\Facades\Storage;

function wording(string $slug, string $section, string $key): LandingContent
{
    return LandingContent::whereHas('section', fn ($q) => $q->where('section_key', $section)->whereHas('page', fn ($p) => $p->where('slug', $slug)))
        ->where('content_key', $key)->firstOrFail();
}

it('changes only the phrases it knows, however they were typed, and can put them back', function () {
    Storage::fake('local');
    $faq = wording('hosts', 'faq', 'items.0.answer');
    $faq->update(['value' => '<p>Basic: review&nbsp;requests, monthly email campaigns and a report. Glen’s own sentence.</p>']);
    $device = wording('hosts', 'faq', 'items.1.answer');
    $device->update(['value' => 'If you cancel, we simply collect the TenaFi device.']);
    $before = $faq->value;

    $this->artisan('tenafi:true-wording --dry-run')->expectsOutputToContain('[hosts/faq] items.0.answer')->expectsOutputToContain('Dry run: nothing was saved')->assertSuccessful();
    expect($faq->fresh()->value)->toBe($before);

    $this->artisan('tenafi:true-wording')->expectsOutputToContain('Backup saved')->assertSuccessful();
    expect($faq->fresh()->value)->toBe('<p>Basic: review requests and monthly email campaigns. The monthly report starts on Starter. Glen’s own sentence.</p>')
        ->and($device->fresh()->value)->toBe('If you cancel, we simply collect the TenaFi device.');
    $this->artisan('tenafi:true-wording')->expectsOutputToContain('Nothing to change')->assertSuccessful();

    $backup = basename(Storage::disk('local')->files('cms-backups')[0]);
    $this->artisan("tenafi:true-wording --restore={$backup}")->assertSuccessful();
    expect($faq->fresh()->value)->toBe($before);
});

it('rewords text pasted from the editor and example screens', function (string $old, string $new) {
    expect(TrueWordingCommand::reword($old))->toBe($new)->and(TrueWordingCommand::reword($new))->toBe($new);
})->with([
    ["head: October\r\nrow: Nights booked direct | 5\r\nrow: OTA fees saved | KES 9,300", "head: October\r\nrow: Returning guests | 5\nrow: Campaign messages sent | 64"],
    ['<p>See&nbsp;what&#39;s&nbsp;working&nbsp;and&nbsp;how&nbsp;your&nbsp;business&nbsp;is&nbsp;growing&nbsp;throughout&nbsp;your&nbsp;12-month&nbsp;programme.</p>', '<p>See how your list is growing and who is coming back.</p>'],
    ["<li>Birthday\u{00A0}and loyalty offers to returning customers</li>", '<li>Birthday offers to returning customers</li>'],
    ['Installed. Live in 3 days. No new internet needed.', 'Installed. Live within 7 days. No new internet needed.'],
]);

it('has nothing to change on pages set up from new', function () {
    $this->artisan('tenafi:true-wording --dry-run')->expectsOutputToContain('Nothing to change')->assertSuccessful();
    expect(LandingPage::count())->toBeGreaterThan(0);
});
