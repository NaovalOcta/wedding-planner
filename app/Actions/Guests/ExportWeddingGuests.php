<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\LazyCollection;

/**
 * Authorized export projection shared by CSV and PDF. Consumes the shared
 * Wedding-scoped query contract, emits all matching rows (not one page) with
 * a stable order, masks phone numbers server-side for every role, and uses
 * WIB for date presentation. Null values project to safe blanks.
 */
class ExportWeddingGuests
{
    public function __construct(private BuildWeddingGuestQuery $builder) {}

    /** @return list<string> */
    public static function columns(): array
    {
        return ['No.', 'Nama Guest', 'No. HP', 'Status Guest', 'RSVP', 'Pax', 'Tanggal Respons'];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LazyCollection<int, array{No.: int, 'Nama Guest': string, 'No. HP': string, 'Status Guest': string, 'RSVP': string, 'Pax': string, 'Tanggal Respons': string}>
     */
    public function rows(Wedding $wedding, array $filters): LazyCollection
    {
        $base = $this->builder->handle($wedding, $filters, true);
        // The shared builder pins guests.* to keep guest identity singular under joins; replace it with the joined projection.
        $base->getQuery()->columns = null;
        $query = $base->leftJoin('rsvps as export_rsvps', 'export_rsvps.guest_id', '=', 'guests.id')
            ->selectRaw('guests.*, export_rsvps.id AS export_rsvp_id, export_rsvps.attendance_status AS export_rsvp_attendance_status, export_rsvps.pax_confirmed AS export_rsvp_pax_confirmed, export_rsvps.change_count AS export_rsvp_change_count, export_rsvps.responded_at AS export_rsvp_responded_at, export_rsvps.confirmed_at AS export_rsvp_confirmed_at');

        return $query->cursor()
            ->map(fn (Guest $guest): array => $this->project($guest))
            ->values()
            ->map(fn (array $row, int $index): array => ['No.' => $index + 1] + $row);
    }

    /**
     * @return array{'Nama Guest': string, 'No. HP': string, 'Status Guest': string, 'RSVP': string, 'Pax': string, 'Tanggal Respons': string}
     */
    private function project(Guest $guest): array
    {
        $rsvpId = $guest->getAttribute('export_rsvp_id');
        $rsvp = null;
        if ($rsvpId !== null) {
            $rsvp = new Rsvp;
            $rsvp->forceFill([
                'id' => $rsvpId,
                'attendance_status' => $guest->getAttribute('export_rsvp_attendance_status'),
                'pax_confirmed' => $guest->getAttribute('export_rsvp_pax_confirmed'),
                'change_count' => $guest->getAttribute('export_rsvp_change_count'),
                'responded_at' => $guest->getAttribute('export_rsvp_responded_at'),
                'confirmed_at' => $guest->getAttribute('export_rsvp_confirmed_at'),
            ]);
        }

        $stateLabel = match (true) {
            $guest->removed_at !== null => 'Dihapus',
            $guest->requires_reconfirmation => 'Menunggu Konfirmasi',
            $rsvp === null => 'Belum RSVP',
            GuestRsvpCapacity::active($guest, $rsvp) => 'Aktif',
            default => 'Perlu Ditinjau',
        };
        $rsvpLabel = match (true) {
            $guest->removed_at !== null => $rsvp !== null && in_array($rsvp->attendance_status, ['hadir', 'tidak_hadir'], true) ? ($rsvp->attendance_status === 'hadir' ? 'Hadir' : 'Tidak Hadir') : 'Dihapus',
            $guest->requires_reconfirmation => 'Menunggu Konfirmasi',
            $rsvp === null => 'Belum RSVP',
            in_array($rsvp->attendance_status, ['hadir', 'tidak_hadir'], true) => $rsvp->attendance_status === 'hadir' ? 'Hadir' : 'Tidak Hadir',
            default => 'Perlu Ditinjau',
        };

        $phone = $guest->phone_normalized ?? $guest->phone_number;

        return [
            'Nama Guest' => $guest->name,
            'No. HP' => $phone === null ? '' : GuestReadData::mask($phone),
            'Status Guest' => $stateLabel,
            'RSVP' => $rsvpLabel,
            'Pax' => $rsvp?->pax_confirmed === null ? '' : (string) $rsvp->pax_confirmed,
            'Tanggal Respons' => $rsvp === null ? '' : CarbonImmutable::parse($rsvp->responded_at)->timezone('Asia/Jakarta')->format('d-m-Y H:i').' WIB',
        ];
    }
}
