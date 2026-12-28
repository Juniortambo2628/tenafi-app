<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plans that start, end and have limits (App\Services\Billing\AccountPlan).
 * The free months use Cashier's own users.trial_ends_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('plan_cancelled_at')->nullable();
            // The last thing we told them about their plan, so it's said once ("7d:2027-03-28").
            $table->string('plan_notice', 40)->nullable();
        });

        Schema::create('message_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the account owner
            $table->char('month', 7); // 2027-01, Kenyan time
            $table->unsignedInteger('sent')->default(0);
            $table->timestamp('told_at')->nullable();
            $table->unique(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_usage');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['plan_cancelled_at', 'plan_notice']);
        });
    }
};
