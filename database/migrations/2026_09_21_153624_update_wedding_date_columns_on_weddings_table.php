<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->date('wedding_end_date')->nullable()->after('wedding_date');
        });

        DB::table('weddings')
            ->whereNull('wedding_end_date')
            ->update([
                'wedding_end_date' => DB::raw('wedding_date'),
            ]);

        Schema::table('weddings', function (Blueprint $table): void {
            $table->date('wedding_end_date')->nullable(false)->change();
            $table->dropColumn('wedding_time');
        });
    }

    /**
     * Reverse the migrations.
     *
     * NOTE: Dropping wedding_time in up() causes data loss for historical time values.
     * Rolling back restores wedding_time with a default placeholder ('00:00:00') to maintain
     * structural schema compatibility for existing rows.
     */
    public function down(): void
    {
        Schema::table('weddings', function (Blueprint $table): void {
            $table->time('wedding_time')->default('00:00:00')->after('wedding_date');
        });

        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropColumn('wedding_end_date');
        });
    }
};
