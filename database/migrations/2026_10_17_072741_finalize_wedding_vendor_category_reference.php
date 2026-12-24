<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('wedding_vendors')->leftJoin('budget_categories', 'budget_categories.id', '=', 'wedding_vendors.budget_category_id')
            ->where(function ($query): void {
                $query->whereNull('budget_categories.id')->orWhere(function ($scope): void {
                    $scope->whereNotNull('budget_categories.wedding_id')
                        ->whereColumn('budget_categories.wedding_id', '!=', 'wedding_vendors.wedding_id');
                });
            })->exists()) {
            throw new RuntimeException('Vendor category mapping must be complete and Wedding-scoped before contraction.');
        }
        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->unsignedBigInteger('budget_category_id')->nullable(false)->change();
            $table->dropColumn('vendor_category');
        });
    }

    public function down(): void
    {
        if (DB::table('wedding_vendors')->exists()) {
            throw new RuntimeException('Vendor category ownership cannot be rolled back while Vendors exist.');
        }
        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->string('vendor_category');
            $table->unsignedBigInteger('budget_category_id')->nullable()->change();
        });
    }
};
