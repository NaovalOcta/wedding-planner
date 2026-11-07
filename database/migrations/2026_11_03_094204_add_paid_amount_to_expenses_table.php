<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->decimal('paid_amount', 15, 0)->nullable()->default(null);
        });
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_paid_amount_range CHECK (paid_amount IS NULL OR (paid_amount >= 0 AND paid_amount <= amount))');
    }

    public function down(): void
    {
        if (DB::table('expenses')->whereNotNull('paid_amount')->exists()) {
            throw new RuntimeException('Rollback refused: recorded Expense payments must be preserved.');
        }
        DB::statement('ALTER TABLE expenses DROP CHECK expenses_paid_amount_range');
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropColumn('paid_amount');
        });
    }
};
