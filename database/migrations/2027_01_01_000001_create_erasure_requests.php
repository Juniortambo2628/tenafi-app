<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People asking for their details to be deleted (/delete-my-details). The OKJT
 * kit's table (its own migrations aren't run here), with when they confirmed
 * that the email is theirs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('okjt_erasure_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->string('name', 120);
            $table->string('email', 191)->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('details')->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('status', 20)->default('received')->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->text('outcome')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('okjt_erasure_requests');
    }
};
