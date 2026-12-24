<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('expenses')->orderBy('id')->each(function (object $expense): void {
            if ($expense->description === null || preg_match('/[^\s\p{Z}]/u', $expense->description) !== 1) {
                throw new RuntimeException('Existing Expense descriptions require approved nonblank purposes before migration.');
            }
        });
        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('wedding_vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vendor_name')->nullable()->change();
            $table->text('description')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('expenses')->exists()) {
            throw new RuntimeException('Expense associations and snapshots must be preserved with a forward migration.');
        }
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('wedding_vendor_id');
            $table->string('vendor_name')->nullable(false)->change();
            $table->text('description')->nullable()->change();
        });
    }
};
