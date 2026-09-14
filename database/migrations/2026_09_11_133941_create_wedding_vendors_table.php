<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('wedding_vendors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wedding_id')->constrained()->restrictOnDelete();
            $table->string('marketplace_vendor_reference')->nullable();
            $table->string('vendor_category');
            $table->string('vendor_name');
            $table->string('contact_person');
            $table->string('phone_number');
            $table->string('email');
            $table->decimal('agreed_price', 15, 0);
            $table->string('booking_status');
            $table->string('payment_status');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wedding_vendors');
    }
};
