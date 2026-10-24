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
        if (Schema::hasTable('guest_message_deliveries')) {
            throw new LogicException('Guest delivery storage already exists. Inspect schema and ledger before a forward recovery.');
        }
        Schema::create('guest_message_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guest_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('moderation_version');
            $table->string('reason_code', 32);
            $table->string('template_version', 32);
            $table->uuid('event_key')->unique();
            $table->string('state', 32)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('claimed_until')->nullable();
            $table->string('provider_reference')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->dateTime('suppressed_at')->nullable();
            $table->unique(['guest_id', 'moderation_version']);
            $table->index(['state', 'next_attempt_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Guest delivery evidence must be preserved with a forward migration.');
    }
};
