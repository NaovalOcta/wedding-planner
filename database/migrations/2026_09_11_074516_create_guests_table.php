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
        Schema::create('guests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wedding_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('guest_group')->nullable();
            $table->string('relationship')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at');
            $table->string('phone_number')->nullable();
            $table->string('email')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('guests');
    }
};
