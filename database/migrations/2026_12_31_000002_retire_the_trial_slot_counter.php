<?php

use App\Models\LandingContent;
use App\Models\LandingPage;
use App\Models\LandingSection;
use Illuminate\Database\Migrations\Migration;

/** The free trial slot counter is gone from the site; its section is switched off, and its words are kept. */
return new class extends Migration
{
    public function up(): void
    {
        LandingSection::where('section_key', 'trial_slots')->update(['is_active' => false]);
        LandingContent::where('content_key', 'show_slots')->where('value', '1')->update(['value' => '0']);
        LandingPage::clearCache();
    }

    public function down(): void
    {
        // Nothing to put back: the counter is gone from the site.
    }
};
