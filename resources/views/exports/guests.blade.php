<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Export Guest - {{ $weddingName }}</title>
<style>
    @@page { size: A4 landscape; margin: 12mm 10mm; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #1a1a1a; margin: 0; }
    h1 { font-size: 12pt; margin: 0 0 1mm 0; }
    .meta { font-size: 7pt; color: #555; margin: 0 0 4mm 0; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    thead { display: table-header-group; }
    th, td { border: 1px solid #d4d4d4; padding: 2pt 4pt; font-size: 7pt; text-align: left; word-wrap: break-word; overflow-wrap: break-word; }
    th { background: #ececec; text-transform: uppercase; font-size: 6pt; letter-spacing: 0.05em; }
    tbody tr:nth-child(even) td { background: #fafafa; }
    tbody tr { page-break-inside: avoid; }
    col.col-no { width: 6%; }
    col.col-name { width: 24%; }
    col.col-phone { width: 17%; }
    col.col-state { width: 15%; }
    col.col-rsvp { width: 14%; }
    col.col-pax { width: 7%; }
    col.col-date { width: 17%; }
</style>
</head>
<body>
    <h1>Export Guest - {{ $weddingName }}</h1>
    <p class="meta">Dicetak {{ $printedAt }} - Telepon disamarkan - {{ count($rows) }} tamu</p>
    <table>
        <colgroup>
            <col class="col-no"><col class="col-name"><col class="col-phone"><col class="col-state"><col class="col-rsvp"><col class="col-pax"><col class="col-date">
        </colgroup>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td>{{ $row[$column] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}">Tidak ada data tamu untuk filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
