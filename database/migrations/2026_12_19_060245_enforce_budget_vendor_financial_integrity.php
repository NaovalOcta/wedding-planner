<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enforce the Budget–Vendor financial references after mapping and guards.
 *
 * This migration must only run after the expand migration, the guarded writers,
 * the owner-approved legacy mapping and the disposable-target compatibility
 * proof. It refuses to touch data that does not already satisfy the invariants.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->assertSourceConsistent();

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropForeign(['budget_id']);
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreign('budget_id')->references('id')->on('budgets')->restrictOnDelete();
            $table->unique('canonical_vendor_id', 'expenses_canonical_vendor_id_unique');
            $table->foreign('canonical_vendor_id')->references('id')->on('wedding_vendors')->restrictOnDelete();
            $table->string('name')->nullable(false)->change();
            $table->boolean('payment_history_protected')->nullable(false)->change();
        });

        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->foreign('budget_id')->references('id')->on('budgets')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE expenses ADD CONSTRAINT expenses_source_check CHECK (source IN ('manual', 'vendor_agreement', 'historical_vendor_agreement'))");
        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_canonical_link_check CHECK ((canonical_vendor_id IS NULL AND source <> \'vendor_agreement\') OR (canonical_vendor_id IS NOT NULL AND source = \'vendor_agreement\'))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('expenses')->whereNotNull('canonical_vendor_id')
            ->orWhere('source', '!=', 'manual')
            ->orWhereNotNull('payment_history_protected')->exists()
            || DB::table('wedding_vendors')->whereNotNull('budget_id')->exists()
            || DB::table('vendor_obligation_resolutions')->exists()) {
            throw new RuntimeException('Budget–Vendor financial data must be preserved with a forward migration.');
        }

        DB::statement('ALTER TABLE expenses DROP CHECK expenses_canonical_link_check');
        DB::statement('ALTER TABLE expenses DROP CHECK expenses_source_check');

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropForeign(['canonical_vendor_id']);
            $table->dropUnique('expenses_canonical_vendor_id_unique');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropForeign(['budget_id']);
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreign('budget_id')->references('id')->on('budgets')->cascadeOnDelete();
            $table->string('name')->nullable()->change();
            $table->boolean('payment_history_protected')->nullable()->default(null)->change();
        });

        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->dropForeign(['budget_id']);
        });
    }

    private function assertSourceConsistent(): void
    {
        $duplicateCanonical = DB::table('expenses')->whereNotNull('canonical_vendor_id')
            ->select('canonical_vendor_id')->groupBy('canonical_vendor_id')->havingRaw('COUNT(*) > 1')->exists();
        $orphanBudget = DB::table('expenses')->leftJoin('budgets', 'budgets.id', '=', 'expenses.budget_id')
            ->whereNull('budgets.id')->exists();
        $orphanVendorBudget = DB::table('wedding_vendors')->leftJoin('budgets', 'budgets.id', '=', 'wedding_vendors.budget_id')
            ->whereNotNull('wedding_vendors.budget_id')->whereNull('budgets.id')->exists();
        $foreignCanonicalVendor = DB::table('expenses')
            ->join('budgets', 'budgets.id', '=', 'expenses.budget_id')
            ->join('wedding_vendors', 'wedding_vendors.id', '=', 'expenses.canonical_vendor_id')
            ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')->exists();
        $orphanCanonicalVendor = DB::table('expenses')->whereNotNull('canonical_vendor_id')
            ->whereNotExists(fn ($query) => $query->select(DB::raw('1'))->from('wedding_vendors')
                ->whereColumn('wedding_vendors.id', '=', 'expenses.canonical_vendor_id'))->exists();
        $foreignVendorBudget = DB::table('wedding_vendors')
            ->join('budgets', 'budgets.id', '=', 'wedding_vendors.budget_id')
            ->whereColumn('budgets.wedding_id', '!=', 'wedding_vendors.wedding_id')->exists();
        $invalidSource = DB::table('expenses')
            ->where(fn ($query) => $query->whereNull('source')
                ->orWhereNotIn('source', ['manual', 'vendor_agreement', 'historical_vendor_agreement']))->exists();
        $invalidName = DB::table('expenses')->where(fn ($query) => $query->whereNull('name')->orWhere('name', ''))->exists();
        $unclassifiedProtection = DB::table('expenses')->whereNull('payment_history_protected')->exists();
        $invalidCanonicalPair = DB::table('expenses')->where(fn ($query) => $query
            ->where(fn ($row) => $row->whereNotNull('canonical_vendor_id')->where('source', '!=', 'vendor_agreement'))
            ->orWhere(fn ($row) => $row->where('source', 'vendor_agreement')
                ->where(fn ($pair) => $pair->whereNull('canonical_vendor_id')->orWhereNull('wedding_vendor_id')
                    ->orWhereColumn('canonical_vendor_id', '!=', 'wedding_vendor_id'))))
            ->exists();
        $invalidHistorical = DB::table('expenses')->where('source', 'historical_vendor_agreement')
            ->where(fn ($query) => $query->whereNotNull('canonical_vendor_id')->orWhereNotNull('wedding_vendor_id'))->exists();
        $invalidMoney = DB::table('expenses')->where(fn ($query) => $query->where('amount', '<', 0)
            ->orWhere(fn ($row) => $row->whereNotNull('paid_amount')
                ->where(fn ($paid) => $paid->where('paid_amount', '<', 0)->orWhereColumn('paid_amount', '>', 'amount'))))->exists();

        if ($duplicateCanonical || $orphanBudget || $orphanVendorBudget || $foreignCanonicalVendor || $orphanCanonicalVendor
            || $foreignVendorBudget || $invalidSource || $invalidName || $unclassifiedProtection
            || $invalidCanonicalPair || $invalidHistorical || $invalidMoney) {
            throw new RuntimeException('Budget–Vendor financial invariants are not satisfied. Complete mapping and guards before enforcement.');
        }
    }
};
