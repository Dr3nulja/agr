<!DOCTYPE html>
<html lang="et">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <title>Näitude ajalugu — {{ $object->address }}, krt {{ $device['location'] ?: '—' }}, {{ $device['devid'] }}</title>
    <style>
        @page { size: A4; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; font-size: 10pt; color: #1f2430; background: #fff; }
        .page { max-width: 186mm; margin: 0 auto; padding: 16px; }
        .toolbar { display: flex; gap: 10px; align-items: center; justify-content: flex-end; padding: 12px 16px; border-bottom: 1px solid #ddd; background: #f6f7fb; position: sticky; top: 0; }
        .toolbar button { padding: 8px 16px; border-radius: 999px; border: 0; background: #3d6be0; color: #fff; font: inherit; cursor: pointer; }
        .toolbar span { color: #666; font-size: 9.5pt; margin-right: auto; }
        h1 { font-size: 15pt; margin: 0 0 6px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #ccd; padding: 3px 8px; text-align: left; }
        th { background: #f0f2f8; font-weight: 600; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
        tr { break-inside: avoid; }
        @media print {
            .toolbar { display: none; }
            .page { padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <span>Salvestamiseks vali printeriks „Salvesta PDF-ina“ / „Save as PDF“.</span>
        <button type="button" onclick="window.print()">🖨 Prindi / salvesta PDF</button>
    </div>

    <div class="page">
        <h1>Näitude ajalugu</h1>
        <div><strong>Aadress:</strong> {{ $object->address }}, {{ $object->City }}</div>
        <div><strong>Korter:</strong> {{ $device['location'] ?: '—' }}</div>
        <div><strong>Seadme nr:</strong> {{ $device['devid'] }} ({{ $device['type_label'] }})</div>
        <div class="muted">
            Periood: {{ $from || $to ? ($from ? date('d.m.Y', strtotime($from)) : '…') . ' – ' . ($to ? date('d.m.Y', strtotime($to)) : '…') : 'kogu ajalugu' }}
            · Koostatud {{ now()->format('d.m.Y H:i') }}
        </div>

        <table>
            <thead><tr><th>Kuupäev</th><th class="num">Näit{{ $device['kind'] === \App\Services\ReadingsService::KIND_WATER ? ', m³' : '' }}</th></tr></thead>
            <tbody>
                @forelse($history as $row)
                    <tr><td>{{ date('d.m.Y H:i', strtotime($row['date'])) }}</td><td class="num">{{ number_format($row['value'], $device['scale'] > 1 ? 3 : 0, '.', ' ') }}</td></tr>
                @empty
                    <tr><td colspan="2" class="muted">Näite pole</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <script>
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
    </script>
</body>
</html>
