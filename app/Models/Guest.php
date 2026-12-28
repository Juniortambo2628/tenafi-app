<?php

namespace App\Models;

use App\Traits\BelongsToHost;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Guest extends Model
{
    use BelongsToHost, HasFactory, SoftDeletes;

    protected $fillable = [
        'property_id',
        'user_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'last_connected',
        'total_visits',
        'source',
        'marketing_opt_in',
        'consent_text',
        'consented_at',
        'device_mac',
        'review_requested_at',
        'review_clicked_at',
        'birthday',
        'birthday_sent_year',
        'notes',
        'opted_out_at',
        'external_id',
        'check_in',
        'check_out',
    ];

    protected $casts = [
        'last_connected' => 'datetime',
        'consented_at' => 'datetime',
        'review_requested_at' => 'datetime',
        'review_clicked_at' => 'datetime',
        'opted_out_at' => 'datetime',
        'marketing_opt_in' => 'boolean',
        'check_in' => 'date',
        'check_out' => 'date',
        // Set when the property changes owner: no campaigns until then (PropertyTransferService).
        'campaign_hold_until' => 'datetime',
    ];

    /**
     * Take everything about these guests off their records, which stay only
     * because an extra was ordered on them. Straight to the database.
     *
     * @param  iterable<int>  $ids
     */
    public static function forget(iterable $ids): void
    {
        $ids = collect($ids)->all();
        DB::table('event_guest')->whereIn('guest_id', $ids)->update(['answer' => null]);
        DB::table('guests')->whereIn('id', $ids)->update([
            'first_name' => 'Former guest', 'last_name' => null, 'email' => null, 'phone' => null, 'user_id' => null,
            'external_id' => null, 'device_mac' => null, 'birthday' => null, 'notes' => null, 'review_token' => null,
            'consent_text' => null, 'marketing_opt_in' => false, 'deleted_at' => now(),
        ]);
    }

    /** The token behind this guest's review and unsubscribe links, made when first needed. */
    public function messageToken(): string
    {
        if (! $this->review_token) {
            do {
                $token = Str::random(8);
            } while (static::where('review_token', $token)->exists());

            $this->forceFill(['review_token' => $token])->save();
        }

        return $this->review_token;
    }

    /**
     * Get the property the guest is associated with.
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Get the user account linked to this guest.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the orders for the guest.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function campaignRecipients()
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    /** The events this guest attended (event accounts). */
    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class)->using(EventAttendance::class)->withPivot(['days', 'answer', 'first_seen_at', 'last_seen_at'])->withTimestamps();
    }
}
