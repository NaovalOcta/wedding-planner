<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('wedding_vendors')->orderBy('id')->each(function (object $vendor): void {
            $matches = DB::table('budget_categories')->where('name', $vendor->vendor_category)
                ->where(fn ($query) => $query->whereNull('wedding_id')->orWhere('wedding_id', $vendor->wedding_id))->count();
            if ($matches !== 1 || ! in_array($vendor->booking_status, ['not_booked', 'booked', 'cancelled'], true)
                || $vendor->payment_status === null || (int) $vendor->agreed_price < 0) {
                throw new RuntimeException('Vendor category/status/price mapping requires an approved data decision before migration.');
            }
        });

        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->foreignId('budget_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('priority')->default('low');
            $table->string('booking_status')->default('not_booked')->change();
            $table->string('payment_status')->default('unpaid')->change();
            $table->string('contact_person')->nullable()->change();
            $table->string('phone_number')->nullable()->change();
            $table->string('email')->nullable()->change();
            $table->decimal('agreed_price', 15, 0)->nullable()->change();
            $table->index(['wedding_id', 'created_at', 'id'], 'wedding_vendors_listing_index');
        });

        DB::transaction(function (): void {
            DB::table('wedding_vendors')->orderBy('id')->each(function (object $vendor): void {
                $categoryId = DB::table('budget_categories')->where('name', $vendor->vendor_category)
                    ->where(fn ($query) => $query->whereNull('wedding_id')->orWhere('wedding_id', $vendor->wedding_id))->soleValue('id');
                DB::table('wedding_vendors')->where('id', $vendor->id)->update(['budget_category_id' => $categoryId]);
            });
        });
    }

    public function down(): void
    {
        if (DB::table('wedding_vendors')->exists()) {
            throw new RuntimeException('Vendor business data must be preserved with a forward migration.');
        }
        Schema::table('wedding_vendors', function (Blueprint $table): void {
            $table->dropForeign(['wedding_id']);
            $table->dropIndex('wedding_vendors_listing_index');
            $table->foreign('wedding_id')->references('id')->on('weddings')->restrictOnDelete();
            $table->dropConstrainedForeignId('budget_category_id');
            $table->dropColumn('priority');
            $table->string('booking_status')->change();
            $table->string('payment_status')->change();
            $table->string('contact_person')->nullable(false)->change();
            $table->string('phone_number')->nullable(false)->change();
            $table->string('email')->nullable(false)->change();
            $table->decimal('agreed_price', 15, 0)->nullable(false)->change();
        });
    }
};
