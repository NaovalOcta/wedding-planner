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
        if (array_intersect(Schema::getColumnListing('guests'), ['reconfirmation_reserved_pax']) !== []) {
            throw new LogicException('The reconfirmation reservation column is already or partially present. Inspect schema and ledger before a forward recovery.');
        }
        Schema::table('guests', function (Blueprint $table): void {
            $table->unsignedTinyInteger('reconfirmation_reserved_pax')->nullable()->comment('Reserved pax held by the current pending reconfirmation reservation; null for legacy unallocated pending grants.');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table): void {
            $table->dropColumn('reconfirmation_reserved_pax');
        });
    }
};
