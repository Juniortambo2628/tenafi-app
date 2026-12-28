<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - a card reference pays once (mpesa_transactions.card_reference is unique);
 * - an order remembers who is owed for it (orders.payee_id);
 * - "auto" billing, which came on by itself with payment keys, becomes off:
 *   from now on only the switch in Admin → Settings → Billing turns it on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mpesa_transactions', function (Blueprint $table) {
            $table->string('card_reference')->nullable()->unique();
        });
        Schema::table('orders', function (Blueprint $table) {
            // No foreign key: what is owed outlives the account.
            $table->unsignedBigInteger('payee_id')->nullable()->index();
        });

        // Orders already paid: the owner at the time. A property handed over
        // since belonged to whoever handed it over first after the payment.
        DB::table('orders')->where('payment_status', 'paid')->orderBy('id')->get(['id', 'property_id', 'paid_at', 'updated_at'])
            ->each(function ($order) {
                $payee = DB::table('property_transfers')->where('property_id', $order->property_id)->whereNotNull('completed_at')
                    ->where('completed_at', '>', $order->paid_at ?? $order->updated_at)->orderBy('completed_at')->value('from_user_id')
                    ?? DB::table('properties')->where('id', $order->property_id)->value('user_id');
                DB::table('orders')->where('id', $order->id)->update(['payee_id' => $payee]);
            });

        DB::table('settings')->where('key', 'billing_enabled')->where('value', 'auto')->update(['value' => 'disabled']);
        Cache::forget('app_settings');
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payee_id']);
            $table->dropColumn('payee_id');
        });
        Schema::table('mpesa_transactions', function (Blueprint $table) {
            $table->dropUnique(['card_reference']);
            $table->dropColumn('card_reference');
        });
    }
};
