<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('appointments')->join('wedding_vendors', 'wedding_vendors.id', '=', 'appointments.wedding_vendor_id')
            ->whereColumn('appointments.wedding_id', '!=', 'wedding_vendors.wedding_id')->exists()) {
            throw new RuntimeException('Appointment vendor ownership requires an approved data decision before migration.');
        }
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropForeign(['wedding_vendor_id']);
            $table->foreign('wedding_vendor_id')->references('id')->on('wedding_vendors')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropForeign(['wedding_vendor_id']);
            $table->foreign('wedding_vendor_id')->references('id')->on('wedding_vendors')->nullOnDelete();
        });
    }
};
