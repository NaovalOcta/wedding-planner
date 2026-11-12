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
        if (Schema::hasTable('phone_verification_challenges')) {
            throw new LogicException('Phone challenge storage already exists. Inspect schema and ledger before a forward recovery.');
        }
        Schema::create('phone_verification_challenges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('wedding_id')->constrained()->restrictOnDelete();
            $table->string('phone_normalized', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('purpose', 32);
            $table->char('session_binding_hash', 64);
            $table->unsignedBigInteger('invitation_generation')->nullable();
            $table->unsignedBigInteger('moderation_version')->nullable();
            $table->char('otp_digest', 64)->nullable();
            $table->string('provider_reference')->nullable();
            $table->dateTime('issued_at');
            $table->dateTime('expires_at');
            $table->dateTime('resend_available_at');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->dateTime('invalidated_at')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->char('proof_digest', 64)->nullable()->unique();
            $table->dateTime('proof_expires_at')->nullable();
            $table->dateTime('consumed_at')->nullable();
            $table->uuid('completed_operation_id')->nullable()->unique();
            $table->char('completed_payload_digest', 64)->nullable();
            $table->dateTime('recovery_expires_at')->nullable();
            $table->index(['wedding_id', 'phone_normalized', 'issued_at'], 'phone_challenges_request_budget_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Verification and recovery evidence must be preserved with a forward migration.');
    }
};
