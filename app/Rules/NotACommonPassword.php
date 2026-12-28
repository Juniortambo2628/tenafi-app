<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Turns down the passwords people reach for first: a well-known word dressed
 * up with numbers and symbols, one repeated character, or a run of numbers.
 * Checked here, so no password leaves the site.
 */
class NotACommonPassword implements ValidationRule
{
    /** Compared once the numbers and symbols at either end are gone. */
    private const WORDS = [
        'password', 'passwords', 'passphrase', 'mypassword', 'thepassword', 'passwordpassword',
        'qwerty', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm', 'qazwsx', 'qazwsxedc', 'abc', 'abcd', 'abcdef', 'abcdefghij',
        'letmein', 'letmeinnow', 'welcome', 'welcomehome', 'welcomeback', 'iloveyou', 'iloveyoubaby', 'changeme', 'changemenow',
        'admin', 'administrator', 'root', 'user', 'guest', 'host', 'login', 'test', 'testing', 'secret', 'default',
        'tenafi', 'tena', 'tenahost', 'wifi', 'guestwifi', 'wifipassword', 'safaricom', 'kenya', 'nairobi', 'mombasa',
        'sunshine', 'princess', 'football', 'baseball', 'superman', 'monkey', 'dragon',
    ];

    private const RUNS = ['01234567890123456789', '98765432109876543210'];

    private const SWAPS = ['@' => 'a', '4' => 'a', '0' => 'o', '1' => 'i', '3' => 'e', '$' => 's', '5' => 's', '7' => 't'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (self::isCommon((string) $value)) {
            $fail('That password is too easy to guess. Try a few words that only you would put together.');
        }
    }

    public static function isCommon(string $password): bool
    {
        $password = mb_strtolower($password);

        if ($password === '' || preg_match('/^(.)\1*$/u', $password)) {
            return true;
        }
        foreach (self::RUNS as $run) {
            if (str_contains($run, $password)) {
                return true;
            }
        }

        // As typed, and with the usual swaps undone (p@ssw0rd).
        $word = preg_replace('/^[^\p{L}]+|[^\p{L}]+$/u', '', $password);

        return (bool) array_intersect([$password, strtr($password, self::SWAPS), $word, strtr($word, self::SWAPS)], self::WORDS);
    }
}
