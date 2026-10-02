<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropForeign(['checklist_id']);
            $table->foreign('checklist_id')->references('id')->on('checklists')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropForeign(['checklist_id']);
            $table->foreign('checklist_id')->references('id')->on('checklists')->nullOnDelete();
        });
    }
};
