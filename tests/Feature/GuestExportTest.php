<?php

use App\Actions\Guests\ExportWeddingGuests;
use App\Models\Guest;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
});

/** @return list<string> */
function exportLines(mixed $response): array
{
    $body = $response->streamedContent();
    $withoutBom = preg_replace('/^\xEF\xBB\xBF/', '', $body);

    return array_values(array_filter(preg_split('/\r\n|\n/', trim($withoutBom))));
}

/** @return list<list<string>> */
function exportRows(mixed $response): array
{
    return array_map('str_getcsv', exportLines($response));
}

function guestExportOwner(): array
{
    [$owner, $wedding] = guestRsvpContext();

    return [$owner, $wedding];
}

function exportUrl(Wedding $wedding, string $format, array $query = []): string
{
    $url = route('weddings.guests.export', [$wedding, $format]);

    return $query === [] ? $url : $url.'?'.http_build_query($query);
}

test('owner downloads a utf-8 csv with bom and the seven approved columns', function () {
    [$owner, $wedding] = guestExportOwner();
    $guest = Guest::factory()->verified()->for($wedding)->create(['phone_number' => '+6281234567890', 'phone_normalized' => '+6281234567890']);
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv'));
    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=utf-8')
        ->assertHeader('x-content-type-options', 'nosniff');
    $disposition = $response->headers->get('content-disposition');
    expect($disposition)->toStartWith('attachment; filename=guests-export-')->toContain('.csv');
    $cacheControl = $response->headers->get('cache-control');
    expect($cacheControl)->toContain('no-store');
    $body = $response->streamedContent();
    expect(substr($body, 0, 3))->toBe("\xEF\xBB\xBF");
    $lines = exportLines($response);
    expect(str_getcsv($lines[0]))->toBe(['No.', 'Nama Guest', 'No. HP', 'Status Guest', 'RSVP', 'Pax', 'Tanggal Respons']);
    expect($lines)->toHaveCount(2);
    $cells = str_getcsv($lines[1]);
    expect($cells[0])->toBe('1')->and($cells[1])->toBe($guest->name)->and($cells[2])->toContain('*')->and($cells[2])->not->toContain('6281234567890')
        ->and($cells[3])->toBe('Aktif')->and($cells[4])->toBe('Hadir')->and($cells[5])->toBe('2')->and($cells[6])->toContain('WIB');
});

test('export is owner-only and denies members revoked members and outsiders', function () {
    [$owner, $wedding] = guestExportOwner();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'Private Guest']);
    $member = User::factory()->create();
    $membership = WeddingMember::factory()->for($member)->for($wedding)->create(['role' => 'member']);

    $this->get(exportUrl($wedding, 'csv'))->assertRedirect(route('login.owner'));
    $this->actingAs($member)->get(exportUrl($wedding, 'csv'))->assertForbidden();
    $this->actingAs($member)->get(exportUrl($wedding, 'pdf'))->assertForbidden();
    $membership->delete();
    $this->actingAs($member)->get(exportUrl($wedding, 'csv'))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(exportUrl($wedding, 'csv'))->assertForbidden();
    expect(Guest::query()->where('wedding_id', $wedding->id)->where('name', 'Private Guest')->exists())->toBeTrue();
});

test('export covers every matching row across pages with stable ordering', function () {
    [$owner, $wedding] = guestExportOwner();
    foreach (range(1, 40) as $i) {
        Guest::factory()->verified()->for($wedding)->create(['name' => 'Tamu '.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'phone_normalized' => '+6281111'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)]);
    }
    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv'));
    $response->assertOk();
    $lines = exportLines($response);
    expect($lines)->toHaveCount(41);
    expect(str_getcsv($lines[1])[0])->toBe('1')->and(str_getcsv($lines[40])[0])->toBe('40')->and(str_getcsv($lines[1])[1])->toBe('Tamu 001');
});

test('export preserves the active filter and search scope instead of the visible page', function () {
    [$owner, $wedding] = guestExportOwner();
    $hadir = Guest::factory()->verified()->for($wedding)->create(['name' => 'Hadir Guest', 'phone_normalized' => '+6282222000001']);
    Rsvp::factory()->for($hadir)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1]);
    Guest::factory()->verified()->for($wedding)->create(['name' => 'Other Guest', 'phone_normalized' => '+6282222000002']);

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv', ['state' => 'hadir']));
    $response->assertOk();
    $lines = exportLines($response);
    expect($lines)->toHaveCount(2)->and(str_getcsv($lines[1])[1])->toBe('Hadir Guest');

    $searched = $this->actingAs($owner)->get(exportUrl($wedding, 'csv', ['search' => 'Other']));
    $searchedLines = exportLines($searched);
    expect($searchedLines)->toHaveCount(2)->and(str_getcsv($searchedLines[1])[1])->toBe('Other Guest');
});

test('export rejects unsupported filters including page input', function () {
    [$owner, $wedding] = guestExportOwner();
    $this->actingAs($owner)->getJson(exportUrl($wedding, 'csv', ['page' => 1]))->assertUnprocessable();
    $this->getJson(exportUrl($wedding, 'csv', ['per_page' => 100]))->assertUnprocessable();
    $this->getJson(exportUrl($wedding, 'csv', ['unexpected' => 'yes']))->assertUnprocessable();
});

test('export masks phone numbers server-side and leaves nulls blank', function () {
    [$owner, $wedding] = guestExportOwner();
    Guest::factory()->for($wedding)->create(['name' => 'No Phone Guest', 'phone_normalized' => null, 'phone_number' => null]);
    Guest::factory()->verified()->for($wedding)->create(['name' => 'Phone Guest', 'phone_number' => '+6281234000001', 'phone_normalized' => '+6281234000001']);

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv'));
    $body = $response->streamedContent();
    expect($body)->not->toContain('+6281234000001')->not->toContain('6281234000001');
    $rows = exportRows($response);
    $byName = [];
    foreach (array_slice($rows, 1) as $cells) {
        $byName[$cells[1]] = $cells;
    }
    expect($byName['No Phone Guest'][2])->toBe('')->and($byName['Phone Guest'][2])->toContain('*');
});

test('export neutralizes formula injection including whitespace-prefixed payloads', function () {
    [$owner, $wedding] = guestExportOwner();
    Guest::factory()->verified()->for($wedding)->create(['name' => '=SUM(1,2)', 'phone_normalized' => '+6283333000001']);
    Guest::factory()->verified()->for($wedding)->create(['name' => "  \t  @cmd", 'phone_normalized' => '+6283333000002']);
    Guest::factory()->verified()->for($wedding)->create(['name' => '-2+3', 'phone_normalized' => '+6283333000003']);

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv'));
    $rows = array_slice(exportRows($response), 1);
    expect($rows)->toHaveCount(3);
    foreach ($rows as $cells) {
        expect($cells[1])->toStartWith("'");
    }
});

test('export preserves unicode content and quotes embedded newlines safely', function () {
    [$owner, $wedding] = guestExportOwner();
    Guest::factory()->verified()->for($wedding)->create(['name' => "Jos\u{00E9} \u{4E2D}\u{6587}", 'phone_normalized' => '+6284444000001']);
    Guest::factory()->verified()->for($wedding)->create(['name' => "First\nSecond", 'phone_normalized' => '+6284444000002']);

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv'));
    $body = $response->streamedContent();
    expect($body)->toContain("Jos\u{00E9}")->toContain("\u{4E2D}\u{6587}");
    $lines = exportLines($response);
    // The embedded newline is quoted inside the cell and still spans physical lines.
    expect($lines)->toHaveCount(4);
});

test('export shows dormant and removed guests with clear state labels', function () {
    [$owner, $wedding] = guestExportOwner();
    $removed = Guest::factory()->verified()->for($wedding)->create(['name' => 'Removed Guest', 'removed_at' => now(), 'phone_normalized' => '+6285555000001']);
    Rsvp::factory()->for($removed)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);
    Guest::factory()->verified()->for($wedding)->create(['name' => 'Pending Guest', 'requires_reconfirmation' => true, 'phone_normalized' => '+6285555000002']);

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv'));
    $byName = [];
    foreach (array_slice(exportRows($response), 1) as $cells) {
        $byName[$cells[1]] = $cells;
    }
    expect($byName['Removed Guest'][3])->toBe('Dihapus')->and($byName['Removed Guest'][4])->toBe('Hadir')->and($byName['Removed Guest'][5])->toBe('2');
    expect($byName['Pending Guest'][3])->toBe('Menunggu Konfirmasi')->and($byName['Pending Guest'][4])->toBe('Menunggu Konfirmasi');
});

test('export is stable for tied sort keys', function () {
    [$owner, $wedding] = guestExportOwner();
    foreach (['Same Name', 'Same Name', 'Another Name'] as $index => $name) {
        Guest::factory()->verified()->for($wedding)->create(['name' => $name, 'created_at' => now()->subDays(3 - $index), 'phone_normalized' => '+628666600000'.($index + 1)]);
    }
    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'csv', ['sort' => 'name', 'direction' => 'asc']));
    $names = array_map(fn ($cells) => $cells[1], array_slice(exportRows($response), 1));
    expect($names)->toBe(['Another Name', 'Same Name', 'Same Name']);
});

test('owner downloads a valid pdf with private headers', function () {
    [$owner, $wedding] = guestExportOwner();
    $guest = Guest::factory()->verified()->for($wedding)->create(['name' => 'PDF Guest', 'phone_number' => '+6281234567890', 'phone_normalized' => '+6281234567890']);
    Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2]);

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'pdf'));
    $response->assertOk()->assertHeader('content-type', 'application/pdf')
        ->assertHeader('x-content-type-options', 'nosniff');
    $disposition = $response->headers->get('content-disposition');
    expect($disposition)->toContain('guests-export-')->toContain('.pdf');
    $cacheControl = $response->headers->get('cache-control');
    expect($cacheControl)->toContain('no-store');
    $body = $response->getContent();
    expect(substr($body, 0, 5))->toBe('%PDF-')->and($body)->toContain('%%EOF')->and(strlen($body))->toBeGreaterThan(1000);
});

test('pdf export of an empty result stays a valid private document', function () {
    [$owner, $wedding] = guestExportOwner();

    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'pdf'));
    $response->assertOk();
    $body = $response->getContent();
    expect(substr($body, 0, 5))->toBe('%PDF-')->and($body)->toContain('%%EOF');
});

test('pdf content masks phone numbers and repeats headers across pages when tooling is available', function () {
    [$owner, $wedding] = guestExportOwner();
    foreach (range(1, 60) as $i) {
        Guest::factory()->verified()->for($wedding)->create(['name' => 'PDF Tamu '.str_pad((string) $i, 3, '0', STR_PAD_LEFT), 'phone_normalized' => '+6289999'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)]);
    }
    $response = $this->actingAs($owner)->get(exportUrl($wedding, 'pdf'));
    $response->assertOk();
    $tmp = tempnam(sys_get_temp_dir(), 'export-').'.pdf';
    file_put_contents($tmp, $response->getContent());
    $txt = $tmp.'.txt';
    exec('pdftotext -layout '.escapeshellarg($tmp).' '.escapeshellarg($txt).' 2>&1', $out, $code);
    if ($code !== 0) {
        @unlink($tmp);
        $this->markTestSkipped('pdftotext is unavailable on this machine.');
    }
    $text = (string) file_get_contents($txt);
    @unlink($tmp);
    @unlink($txt);
    expect($text)->not->toContain('+628999900001')->not->toContain('628999900001');
    expect(substr_count($text, 'NAMA GUEST'))->toBeGreaterThanOrEqual(2);
    expect(substr_count($text, "\f"))->toBeGreaterThanOrEqual(1);
});

test('export reads all matching rows with a bounded number of queries', function () {
    [$owner, $wedding] = guestExportOwner();
    foreach (range(1, 25) as $i) {
        $guest = Guest::factory()->verified()->for($wedding)->create(['phone_normalized' => '+6287777'.str_pad((string) $i, 5, '0', STR_PAD_LEFT)]);
        Rsvp::factory()->for($guest)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1]);
    }
    DB::flushQueryLog();
    DB::enableQueryLog();
    $rows = app(ExportWeddingGuests::class)->rows($wedding, [])->all();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();
    expect($rows)->toHaveCount(25)->and($queries)->toBeLessThanOrEqual(3);
});
