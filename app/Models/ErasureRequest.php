<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Support\Str;
use Okjt\Kit\Privacy\ErasureRequest as KitErasureRequest;

/**
 * Someone asking for their details to be deleted: the kit's request, plus
 * whether they have shown that the email is theirs (the button in our email).
 */
class ErasureRequest extends KitErasureRequest
{
    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    /**
     * What an admin still has to check is theirs before anything is deleted.
     * Anyone can type someone else's number.
     *
     * @return list<string>
     */
    public function unproven(): array
    {
        return array_values(array_filter([$this->confirmed_at ? null : $this->email, $this->phone]));
    }

    /** Once done, the request only shows that it was: "A.", "a…@example.com", "…678". */
    public function hideContact(): void
    {
        $this->forceFill([
            'name' => Str::upper(mb_substr(trim($this->name), 0, 1)).'.',
            'email' => $this->email ? mb_substr($this->email, 0, 1).'…@'.Str::after($this->email, '@') : null,
            'phone' => $this->phone ? '…'.substr($this->phone, -3) : null,
            'details' => null,
        ])->save();
    }

    /** The open request for exactly these, so asking twice doesn't make two. */
    public static function openFor(?string $email, ?string $phone): ?self
    {
        return static::where('status', self::RECEIVED)->where('email', $email)->where('phone', $phone)->first();
    }

    public static function tidy(array $data): array
    {
        return [
            'name' => trim($data['name']),
            'email' => filled($data['email'] ?? null) ? Str::lower(trim($data['email'])) : null,
            'phone' => Phone::toE164($data['phone'] ?? null),
            'details' => $data['details'] ?? null,
        ];
    }
}
