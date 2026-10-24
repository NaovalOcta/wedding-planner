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
        Schema::create('guest_otp_request_reservations', function (Blueprint $table): void {
            $table->id();
            $table->char('wedding_key', 64);
            $table->char('phone_key', 64);
            $table->char('ip_key', 64);
            $table->dateTime('reserved_at', 6)->index();
            $table->index(['wedding_key', 'reserved_at']);
            $table->index(['phone_key', 'reserved_at']);
            $table->index(['ip_key', 'reserved_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('OTP abuse accounting must be preserved until its authorized retention period has elapsed.');
    }
};
