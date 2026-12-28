<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What went wrong on each day, counted (App\Models\Problem). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problems', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('kind', 20);
            $table->string('name', 160);
            $table->unsignedInteger('times')->default(0);
            $table->timestamp('last_at')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->unique(['day', 'kind', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('problems');
    }
};
