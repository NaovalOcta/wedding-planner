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
        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->unsignedBigInteger('budget_id')->nullable();
            $table->string('financial_sync_state')->default('pending_review');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->text('description')->nullable()->change();
            $table->string('name')->nullable();
            $table->string('source')->default('manual');
            $table->unsignedBigInteger('canonical_vendor_id')->nullable();
            $table->boolean('payment_history_protected')->nullable()->default(null);
        });

        Schema::create('vendor_obligation_resolutions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wedding_id_snapshot');
            $table->string('cycle_token', 128);
            $table->unsignedBigInteger('vendor_id_snapshot')->nullable();
            $table->unsignedBigInteger('expense_id_snapshot')->nullable();
            $table->unsignedBigInteger('budget_id_snapshot')->nullable();
            $table->unsignedBigInteger('actor_id_snapshot')->nullable();
            $table->char('actor_reference', 64);
            $table->timestamp('confirmed_at');
            $table->string('operation', 32);
            $table->string('outcome', 32);
            $table->decimal('amount', 15, 0);
            $table->decimal('paid_amount', 15, 0)->nullable();
            $table->boolean('payment_history_protected');
            $table->char('state_fingerprint', 64);
            $table->string('idempotency_key', 128)->unique();
            $table->index(['wedding_id_snapshot', 'cycle_token', 'confirmed_at'], 'vendor_obligation_resolutions_scope_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('vendor_obligation_resolutions')->exists()
            || DB::table('expenses')->whereNotNull('name')->orWhere('source', '!=', 'manual')
                ->orWhereNotNull('canonical_vendor_id')->orWhereNotNull('payment_history_protected')
                ->orWhereNull('description')->exists()
            || DB::table('wedding_vendors')->whereNotNull('budget_id')->orWhere('financial_sync_state', '!=', 'pending_review')->exists()) {
            throw new RuntimeException('Budget–Vendor financial data must be preserved with a forward migration.');
        }

        Schema::table('expenses', function (Blueprint $table): void {
            $table->text('description')->nullable(false)->change();
        });

        Schema::drop('vendor_obligation_resolutions');

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropColumn(['name', 'source', 'canonical_vendor_id', 'payment_history_protected']);
        });

        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->dropColumn(['budget_id', 'financial_sync_state']);
        });
    }
};
