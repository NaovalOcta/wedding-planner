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
        Schema::table('wedding_members', function (Blueprint $table): void {
            $table->unsignedBigInteger('owner_user_id')
                ->nullable()
                ->virtualAs("CASE WHEN role = 'owner' THEN user_id ELSE NULL END");
            $table->unique('owner_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('wedding_members', function (Blueprint $table): void {
            $table->dropUnique(['owner_user_id']);
            $table->dropColumn('owner_user_id');
        });
    }
};
