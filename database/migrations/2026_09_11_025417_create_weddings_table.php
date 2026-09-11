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
        Schema::create('weddings', function (Blueprint $table): void {
            $table->id();
            $table->string('wedding_name');
            $table->string('bride_name');
            $table->string('groom_name');
            $table->date('wedding_date');
            $table->time('wedding_time');
            $table->text('description')->nullable();
            $table->string('status')->nullable();
            $table->unsignedInteger('rsvp_deadline_days_before');
            $table->string('onboarding_status');
            $table->unsignedInteger('initial_guest_count')->nullable();
            $table->string('venue');
            $table->string('address');
            $table->string('city');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('weddings');
    }
};
