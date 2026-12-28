<?php

use App\Models\Property;
use App\Services\ReviewRequestService;
use App\Support\SplashDesign;
use Illuminate\Database\Migrations\Migration;

/**
 * Businesses' review requests go out three hours after a visit, not a day.
 * Only where they have never been switched on: a time somebody is using stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Property::where('review_requests_enabled', false)->where('review_request_delay_hours', ReviewRequestService::STAY_DELAY_HOURS)
            ->get()->filter(fn (Property $property) => SplashDesign::isBusiness($property))
            ->each(fn (Property $property) => $property->forceFill(['review_request_delay_hours' => ReviewRequestService::VISIT_DELAY_HOURS])->saveQuietly());
    }

    public function down(): void
    {
        // The hours are the owner's to change on the property's Edit page.
    }
};
