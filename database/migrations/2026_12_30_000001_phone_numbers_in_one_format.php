<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Numbers saved as they were typed ("0722 000 000") become the shape people
 * sign in with ("+254722000000"). One that isn't a phone number, or that
 * another login already uses, is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('phone_number')->orderBy('id')->get(['id', 'phone_number'])->each(function ($user) {
            $phone = Phone::toE164($user->phone_number);
            if ($phone === $user->phone_number || ! Phone::isValid($phone) || DB::table('users')->where('phone_number', $phone)->exists()) {
                return;
            }
            DB::table('users')->where('id', $user->id)->update(['phone_number' => $phone]);
        });
    }

    public function down(): void {}
};
