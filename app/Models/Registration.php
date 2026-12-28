<?php

namespace App\Models;

use App\Support\TrialSlots;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Registration extends Model
{
    use HasFactory;

    public const TYPE_HOST = 'host';

    public const TYPE_BUSINESS = 'business';

    /** Event quote requests from /events (not free-trial sign-ups). */
    public const TYPE_EVENT = 'event';

    public const TYPES = [self::TYPE_HOST, self::TYPE_BUSINESS, self::TYPE_EVENT];

    /** The free trial is for rentals and businesses; event quotes don't take a slot. */
    public const TRIAL_TYPES = [self::TYPE_HOST, self::TYPE_BUSINESS];

    protected $fillable = [
        'type',
        'email',
        'first_name',
        'last_name',
        'property_type',
        'property_count',
        'units',
        'primary_platform',
        'biggest_challenge',
        'location',
        'phone',
        'message',
        'referral_source',
        'status',
        'agree_updates',
        'business_name',
        'answers',
        'consent_text',
        'consented_at',
        'consent_ip',
        'source_page',
        'user_id',
    ];

    protected $casts = [
        'property_count' => 'integer',
        'agree_updates' => 'boolean',
        'answers' => 'array',
        'consented_at' => 'datetime',
    ];

    /** The account made from this sign-up, once there is one. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Still needs an account, and nobody has closed it. */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('user_id')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'inactive'));
    }

    public function scopeWithAccount(Builder $query): void
    {
        $query->whereNotNull('user_id');
    }

    public function scopeClosed(Builder $query): void
    {
        $query->whereNull('user_id')->where('status', 'inactive');
    }

    /**
     * The sign-up this person already made for this place, or a new one. A
     * different place is a sign-up of its own, so neither is lost.
     */
    public static function applying(string $phone, string $type, ?string $place = null): self
    {
        $name = fn (?string $value) => Str::lower(trim((string) $value));
        $earlier = static::where('phone', $phone)->where('type', $type)->latest('id')->get()
            // One still being dealt with first.
            ->sortBy(fn (self $r) => $r->user_id !== null)
            ->first(fn (self $r) => $name($place) === '' || $name($r->place()) === '' || $name($r->place()) === $name($place));

        return $earlier ?? new static(['phone' => $phone, 'type' => $type]);
    }

    /** What they call the place, or the event. */
    public function place(): ?string
    {
        return $this->business_name ?: ($this->answers['eventName'] ?? null);
    }

    /** They came back after the team closed it: it's waiting again. */
    public function reopen(): void
    {
        if ($this->user_id === null && $this->status === 'inactive') {
            $this->status = 'active';
        }
    }

    /** waiting, account or closed: read from the account itself, never set by hand. */
    public function stage(): string
    {
        return match (true) {
            $this->user_id !== null => 'account',
            $this->status === 'inactive' => 'closed',
            default => 'waiting',
        };
    }

    protected static function booted(): void
    {
        // Every sign-up is a trial booking; the public slot counter must see it straight away.
        static::saved(fn () => TrialSlots::forget());
        static::deleted(fn () => TrialSlots::forget());
    }
}
