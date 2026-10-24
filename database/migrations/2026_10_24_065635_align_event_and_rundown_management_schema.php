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
        if (Schema::hasColumn('events', 'deleted_at') || Schema::hasColumn('events', 'lock_version')) {
            throw new RuntimeException('Unexpected partial Event schema. Review a forward repair before continuing.');
        }
        if (DB::table('events')->whereNotIn('status', ['Draft', 'Scheduled', 'Completed', 'Cancelled'])->exists()) {
            throw new RuntimeException('Unknown Event lifecycle values require an approved remediation.');
        }
        Schema::table('events', function (Blueprint $table): void {
            $table->softDeletes();
            $table->unsignedBigInteger('lock_version')->default(0);
        });
        Schema::table('rundown_items', function (Blueprint $table): void {
            $table->dateTime('start_at')->nullable()->change();
            $table->dateTime('end_at')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('rundown_items')->whereNull('start_at')->orWhereNull('end_at')->exists()
            || DB::table('events')->whereNotNull('deleted_at')->orWhere('lock_version', '>', 0)->exists()) {
            throw new RuntimeException('Rollback would discard unscheduled, recoverable, or revision data.');
        }
        Schema::table('rundown_items', function (Blueprint $table): void {
            $table->dateTime('start_at')->nullable(false)->change();
            $table->dateTime('end_at')->nullable(false)->change();
        });
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn(['deleted_at', 'lock_version']);
        });
    }
};
