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
        if (array_intersect(Schema::getColumnListing('guests'), ['phone_normalized', 'phone_verified_at', 'removed_at', 'removal_reason_code', 'moderation_version', 'requires_reconfirmation']) !== []) {
            throw new LogicException('Guest identity expansion is already or partially present. Inspect schema and ledger before a forward recovery.');
        }
        Schema::table('guests', function (Blueprint $table): void {
            $table->string('phone_normalized', 16)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('phone_verified_at')->nullable();
            $table->dateTime('removed_at')->nullable();
            $table->string('removal_reason_code', 32)->nullable();
            $table->unsignedBigInteger('moderation_version')->default(0);
            $table->boolean('requires_reconfirmation')->default(false);
            $table->unique(['wedding_id', 'phone_normalized']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Guest identity and moderation facts must be preserved with a forward migration.');
    }
};
