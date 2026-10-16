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
        if (DB::table('budget_categories')->exists()) {
            throw new RuntimeException('Budget category ownership requires an approved mapping before upgrading populated categories.');
        }

        if (DB::table('weddings')->where('id', 0)->exists()) {
            throw new RuntimeException('Wedding ID zero conflicts with the global category namespace.');
        }

        Schema::table('budget_categories', function (Blueprint $table): void {
            $table->string('name')->collation('utf8mb4_bin')->change();
            $table->foreignId('wedding_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('category_scope_id')->virtualAs('COALESCE(wedding_id, 0)');
            $table->unique(['category_scope_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('budget_categories')->whereNotNull('wedding_id')->exists()) {
            throw new RuntimeException('Custom category ownership must be preserved with a forward migration.');
        }

        Schema::table('budget_categories', function (Blueprint $table): void {
            $table->dropUnique(['category_scope_id', 'name']);
            $table->dropColumn('category_scope_id');
            $table->dropConstrainedForeignId('wedding_id');
            $table->string('name')->collation('utf8mb4_unicode_ci')->change();
        });
    }
};
