<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (array_intersect(Schema::getColumnListing('guests'), ['reconfirmation_generation', 'reconfirmation_issued_at', 'reconfirmation_expires_at', 'reconfirmation_consumed_at']) !== []
            || array_intersect(Schema::getColumnListing('phone_verification_challenges'), ['reconfirmation_guest_id', 'reconfirmation_generation']) !== []) {
            throw new LogicException('Reconfirmation expansion is already or partially present. Inspect schema and ledger before forward recovery.');
        }
        Schema::table('guests', function (Blueprint $table): void {
            $table->unsignedBigInteger('reconfirmation_generation')->default(0);
            $table->dateTime('reconfirmation_issued_at')->nullable();
            $table->dateTime('reconfirmation_expires_at')->nullable();
            $table->dateTime('reconfirmation_consumed_at')->nullable();
        });
        Schema::table('phone_verification_challenges', function (Blueprint $table): void {
            $table->foreignId('reconfirmation_guest_id')->nullable()->constrained('guests')->restrictOnDelete();
            $table->unsignedBigInteger('reconfirmation_generation')->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Reconfirmation evidence requires a reviewed forward migration.');
    }
};
