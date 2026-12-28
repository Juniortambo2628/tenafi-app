<?php

namespace App\Models;

use App\Traits\BelongsToHost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use BelongsToHost, HasFactory;

    protected $fillable = [
        'guest_id',
        'property_id',
        'amenity_id',
        'status',
        'total',
        'payment_status',
        'payer_phone',
        'mpesa_checkout_request_id',
        'mpesa_callback_token',
        'mpesa_receipt',
        'paid_at',
        'platform_fee',
        'settled_at',
        'payee_id',
    ];

    /** The M-Pesa callback token is a secret: it never goes to the browser or the API. */
    protected $hidden = ['mpesa_callback_token'];

    protected $casts = [
        'total' => 'decimal:2',
        'platform_fee' => 'decimal:2',
        'paid_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    /** Who is owed for it: the owner when it was paid. */
    public function payee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payee_id')->withTrashed(); // a closed account's too
    }

    /** What the host is owed for this order once it's paid. */
    public function getHostPayoutAttribute(): float
    {
        return round((float) $this->total - (float) $this->platform_fee, 2);
    }

    /** Money the host has made: paid by M-Pesa, or paid at the property and fulfilled. */
    public function scopeEarned(Builder $query): void
    {
        $query->where('orders.status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('payment_status', 'paid')
                ->orWhere(fn ($q) => $q->where('orders.status', 'fulfilled')->whereIn('payment_status', ['unpaid', 'not_required'])));
    }

    /** A failed payment the guest may try again: not when money did arrive, in the wrong amount. */
    public function scopeRetryable(Builder $query): void
    {
        $query->where('orders.status', 'pending')->where('payment_status', 'failed')->whereNull('mpesa_receipt');
    }

    public function canRetry(): bool
    {
        return $this->status === 'pending' && $this->payment_status === 'failed' && ! $this->mpesa_receipt;
    }

    /**
     * Get the guest who placed the order.
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * Get the property where the order was placed.
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Get the amenity that was ordered.
     */
    public function amenity(): BelongsTo
    {
        return $this->belongsTo(Amenity::class);
    }
}
