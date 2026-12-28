<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Kenyan time. Times are stored in UTC; people pick and read them, and days
 * begin and end, in Kenya.
 */
class LocalTime
{
    public const ZONE = 'Africa/Nairobi';

    public static function now(): Carbon
    {
        return Carbon::now(self::ZONE);
    }

    /** A stored moment as the clock in Kenya shows it. */
    public static function of(DateTimeInterface $moment): Carbon
    {
        return Carbon::instance($moment)->setTimezone(self::ZONE);
    }

    public static function show(DateTimeInterface $moment, string $format = 'j M Y, H:i'): string
    {
        return self::of($moment)->format($format);
    }

    /** A date and time someone picked, as the moment to store. */
    public static function read(?string $picked): ?Carbon
    {
        return filled($picked) ? Carbon::parse($picked, self::ZONE)->utc() : null;
    }

    /** The date in Kenya now (or at a moment), to compare with date columns. */
    public static function today(?DateTimeInterface $moment = null): string
    {
        return ($moment ? self::of($moment) : self::now())->toDateString();
    }

    /** When a day in Kenya begins, to compare with stored times. */
    public static function startOfDay(DateTimeInterface|string|null $date = null): Carbon
    {
        $date = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : ($date ?? self::today());

        return Carbon::parse($date, self::ZONE)->startOfDay()->utc();
    }

    /** When a month in Kenya begins: this one, or the month of a date. */
    public static function startOfMonth(?DateTimeInterface $date = null): Carbon
    {
        return Carbon::parse($date?->format('Y-m-d') ?? self::today(), self::ZONE)->startOfMonth()->utc();
    }
}
