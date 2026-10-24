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
        if (array_intersect(Schema::getColumnListing('weddings'), ['guest_invitation_token_hash', 'guest_invitation_token_encrypted', 'guest_invitation_generation', 'guest_invitation_expires_at', 'guest_invitation_invalidated_at', 'rsvp_max_pax', 'rsvp_capacity_enabled', 'rsvp_capacity']) !== []) {
            throw new LogicException('Guest invitation expansion is already or partially present. Inspect schema and ledger before a forward recovery.');
        }
        if (DB::table('weddings')->exists()) {
            throw new LogicException('Wedding RSVP settings require a current compatibility audit before upgrading populated Weddings.');
        }
        Schema::table('weddings', function (Blueprint $table): void {
            $table->char('guest_invitation_token_hash', 64)->nullable()->unique();
            $table->text('guest_invitation_token_encrypted')->nullable();
            $table->unsignedBigInteger('guest_invitation_generation')->default(0);
            $table->dateTime('guest_invitation_expires_at')->nullable()->comment('UTC monotonic expiry ceiling within a generation; date writers may tighten but never extend.');
            $table->dateTime('guest_invitation_invalidated_at')->nullable()->comment('Terminal within a generation; only explicit replacement may clear.');
            $table->unsignedTinyInteger('rsvp_max_pax')->default(2);
            $table->boolean('rsvp_capacity_enabled')->default(false);
            $table->unsignedInteger('rsvp_capacity')->nullable();
            $table->unsignedInteger('rsvp_deadline_days_before')->default(15)->change();
        });
        DB::statement('ALTER TABLE weddings ADD CONSTRAINT weddings_rsvp_max_pax_check CHECK (rsvp_max_pax BETWEEN 1 AND 5), ADD CONSTRAINT weddings_rsvp_deadline_offset_check CHECK (rsvp_deadline_days_before BETWEEN 1 AND 365)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Guest invitation and RSVP settings must be preserved with a forward migration.');
    }
};
