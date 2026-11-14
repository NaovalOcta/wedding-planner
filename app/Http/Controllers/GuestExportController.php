<?php

namespace App\Http\Controllers;

use App\Actions\Guests\ExportWeddingGuests;
use App\Actions\Weddings\ResolveWeddingMembership;
use App\Http\Requests\Guests\ExportGuestsRequest;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Owner-only export download of all authorized rows matching the shared
 * search/filter/sort contract (not one page). Phone numbers are masked
 * server-side for every role; authorization is rechecked at download time.
 */
class GuestExportController extends Controller
{
    public function __invoke(ExportGuestsRequest $request, Wedding $wedding, string $format, ExportWeddingGuests $export): Response|StreamedResponse
    {
        $actor = $request->user();
        $membership = app(ResolveWeddingMembership::class);
        if ($actor === null || ! $actor->isEligibleForWeddingInvitation()) {
            throw new AuthorizationException;
        }
        if (! (new WeddingPolicy($membership))->view($actor, $wedding)) {
            throw new AuthorizationException;
        }
        if ($membership->handle($actor, $wedding)?->role !== 'owner') {
            throw new AuthorizationException;
        }
        $filters = $request->exportFilters();
        abort_unless(in_array($format, ['csv', 'pdf'], true), 404);

        return $format === 'csv'
            ? $this->csv($wedding, $filters, $export)
            : $this->pdf($wedding, $filters, $export);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function csv(Wedding $wedding, array $filters, ExportWeddingGuests $export): StreamedResponse
    {
        $filename = $this->filename($wedding, 'csv');

        return response()->streamDownload(function () use ($export, $filters, $wedding): void {
            $rows = $export->rows($wedding, $filters);
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ExportWeddingGuests::columns(), ',', '"', '\\', "\r\n");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn (mixed $value): string => self::neutralizeCsvCell((string) $value), $row), ',', '"', '\\', "\r\n");
            }
            fclose($out);
        }, $filename, $this->downloadHeaders('text/csv; charset=utf-8'));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function pdf(Wedding $wedding, array $filters, ExportWeddingGuests $export): Response
    {
        $columns = ExportWeddingGuests::columns();
        $rows = $export->rows($wedding, $filters)->all();

        $html = view('exports.guests', [
            'columns' => $columns,
            'rows' => $rows,
            'weddingName' => $wedding->wedding_name,
            'printedAt' => now('Asia/Jakarta')->format('d-m-Y H:i').' WIB',
        ])->render();

        $pdf = app('dompdf.wrapper');
        $pdf->loadHTML($html);
        $pdf->setPaper('A4', 'landscape');

        return response($pdf->output(), 200, $this->downloadHeaders('application/pdf') + [
            'Content-Disposition' => 'attachment; filename="'.$this->filename($wedding, 'pdf').'"',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function downloadHeaders(string $contentType): array
    {
        return ['Content-Type' => $contentType, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
    }

    private function filename(Wedding $wedding, string $extension): string
    {
        return sprintf('guests-export-%s-%s.%s', $wedding->id, now('Asia/Jakarta')->format('Ymd-His'), $extension);
    }

    /**
     * Neutralize spreadsheet formula evaluation even when the payload is preceded
     * by whitespace or control characters. The content itself is kept.
     */
    private static function neutralizeCsvCell(string $value): string
    {
        $withoutLeading = preg_replace('/^[\s\p{Cc}]+/u', '', $value) ?? '';
        if ($withoutLeading !== '' && str_contains('=+-@', $withoutLeading[0])) {
            return "'".$value;
        }

        return $value;
    }
}
