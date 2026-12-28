<?php

namespace App\Models;

use App\Services\CampaignLinks;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'property_id',
        'audience_property_id',
        'audience_event_id',
        'name',
        'type',
        'status',
        'subject',
        'content',
        'trigger_event',
        'trigger_delay',
        'target_audience',
        'audience_from',
        'audience_to',
        'schedule_trigger',
        'scheduled_at',
        'total_sent',
        'total_opened',
        'total_clicked',
        'activated_at',
        'sent_at',
    ];

    protected $casts = [
        'total_sent' => 'integer',
        'total_opened' => 'integer',
        'total_clicked' => 'integer',
        'audience_from' => 'date',
        'audience_to' => 'date',
        'scheduled_at' => 'datetime',
        'activated_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Links already sent keep going where they did when the message is edited.
        static::updating(function (Campaign $campaign) {
            if ($campaign->isDirty(['content', 'type'])) {
                $campaign->recipients()->whereNull('links')->update([
                    'links' => json_encode(CampaignLinks::all($campaign->getOriginal('content'), $campaign->getOriginal('type') === 'email')),
                ]);
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function recipients()
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function events()
    {
        return $this->hasMany(MarketingEvent::class);
    }

    public function getOpenRateAttribute(): float
    {
        return $this->total_sent > 0
            ? round(($this->total_opened / $this->total_sent) * 100, 1)
            : 0;
    }

    /**
     * Guests who opted out with this as the last campaign they had been sent,
     * out of everyone it went to.
     */
    public function getUnsubscribeRateAttribute(): float
    {
        if (! $this->total_sent) {
            return 0;
        }

        $left = $this->recipients()
            ->join('guests', 'guests.id', '=', 'campaign_recipients.guest_id')
            ->whereColumn('guests.opted_out_at', '>=', 'campaign_recipients.created_at')
            ->whereNotExists(fn ($q) => $q->from('campaign_recipients as later')
                ->whereColumn('later.guest_id', 'campaign_recipients.guest_id')
                ->whereColumn('later.id', '>', 'campaign_recipients.id')
                ->whereColumn('later.created_at', '<=', 'guests.opted_out_at'))
            ->count();

        return round($left / $this->total_sent * 100, 1);
    }

    public function getClickRateAttribute(): float
    {
        return $this->total_sent > 0
            ? round(($this->total_clicked / $this->total_sent) * 100, 1)
            : 0;
    }
}
