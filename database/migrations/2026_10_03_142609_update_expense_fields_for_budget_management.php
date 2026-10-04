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
        if (DB::table('expenses')->exists()) {
            throw new RuntimeException(
                'Cannot add required expenses.vendor_name to populated expenses. An approved vendor backfill decision is required.'
            );
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->string('vendor_name')->after('budget_id');
            $table->text('description')->nullable()->change();
            $table->text('notes')->nullable()->after('description');
            $table->string('payment_status')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('expenses')->exists()) {
            throw new RuntimeException(
                'Cannot roll back the expense contract while expenses exist. Preserve vendor names, notes, and nullable values with a forward migration.'
            );
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->text('description')->nullable(false)->change();
            $table->string('payment_status')->nullable(false)->change();
            $table->dropColumn(['vendor_name', 'notes']);
        });
    }
};
