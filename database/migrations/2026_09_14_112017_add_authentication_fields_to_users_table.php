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
        Schema::table('users', function (Blueprint $table): void {
            $table->string('phone_number')->nullable()->after('email');
            $table->string('password')->nullable()->change();
            $table->string('account_status')->default('active')->after('password');
            $table->timestamp('deactivated_at')->nullable()->after('account_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['phone_number', 'account_status', 'deactivated_at']);
            $table->string('password')->nullable(false)->change();
        });
    }
};
