<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('recurrence_groups')) {
            throw new LogicException('Recurrence group table already exists; inspect schema and ledger before recovery.');
        }
        Schema::create('recurrence_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wedding_id')->constrained()->restrictOnDelete();
            $table->date('anchor_date');
            $table->unsignedInteger('recurrence_interval');
            $table->string('recurrence_unit', 10);
            $table->unsignedInteger('recurrence_count');
            $table->timestamps();
            $table->index(['wedding_id', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('recurrence_groups')->exists()) {
            throw new LogicException('Populated recurrence groups cannot be dropped.');
        }
        Schema::drop('recurrence_groups');
    }
};
