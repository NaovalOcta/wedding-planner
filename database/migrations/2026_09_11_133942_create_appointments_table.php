<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wedding_id')->constrained()->restrictOnDelete();
            $table->foreignId('wedding_vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('start_at');
            $table->unsignedInteger('duration');
            $table->string('location');
            $table->string('status');
            $table->boolean('recurrence_enabled');
            $table->integer('recurrence_interval')->nullable();
            $table->string('recurrence_unit')->nullable();
            $table->integer('recurrence_count')->nullable();
            $table->boolean('reminder_enabled');
            $table->integer('reminder_offset')->nullable();
            $table->string('reminder_unit')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
