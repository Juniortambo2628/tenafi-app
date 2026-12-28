<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MpesaTransaction extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'user_id',
        'MerchantRequestID',
        'CheckoutRequestID',
        'Amount',
        'MpesaReceiptNumber',
        'PhoneNumber',
        'Status',
        'ResultDesc',
        'meta',
        'callback_token',
        'card_reference',
    ];

    /** The callback token is a secret: it never goes to the browser. */
    protected $hidden = ['callback_token'];

    protected $casts = [
        'meta' => 'array',
    ];

    /** What a practice payment's CheckoutRequestID starts with: no money moved. */
    public const PRACTICE = 'SIM_';

    public function scopePractice(Builder $query): void
    {
        $query->where('CheckoutRequestID', 'like', self::PRACTICE.'%')->where('MerchantRequestID', 'like', 'mpesa_%');
    }

    /** Payments that count as money. */
    public function scopeReal(Builder $query): void
    {
        $query->whereNotIn('id', self::query()->practice()->select('id'));
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed(); // a closed account's too
    }

    public function getMerchantRequestIdAttribute(): ?string
    {
        return $this->attributes['MerchantRequestID'] ?? null;
    }

    public function getCheckoutRequestIdAttribute(): ?string
    {
        return $this->attributes['CheckoutRequestID'] ?? null;
    }

    public function getAmountAttribute(): float
    {
        return (float) ($this->attributes['Amount'] ?? 0);
    }

    public function getMpesaReceiptNumberAttribute(): ?string
    {
        return $this->attributes['MpesaReceiptNumber'] ?? null;
    }

    public function getPhoneNumberAttribute(): ?string
    {
        return $this->attributes['PhoneNumber'] ?? null;
    }

    public function getStatusAttribute(): ?string
    {
        return $this->attributes['Status'] ?? null;
    }

    public function getResultDescAttribute(): ?string
    {
        return $this->attributes['ResultDesc'] ?? null;
    }
}
