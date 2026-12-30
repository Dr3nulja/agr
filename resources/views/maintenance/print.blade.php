<!DOCTYPE html>
<html lang="et">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <title>Hoolduse aruanne{{ $addresses->count() === 1 ? ' — ' . $items->first()->address : '' }}</title>
    <style>
        @page { size: A4; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; font-size: 10.5pt; color: #1f2430; background: #fff; }
        .page { max-width: 186mm; margin: 0 auto; padding: 16px; }
        .toolbar { display: flex; gap: 10px; align-items: center; justify-content: flex-end; padding: 12px 16px; border-bottom: 1px solid #ddd; background: #f6f7fb; position: sticky; top: 0; }
        .toolbar button { padding: 8px 16px; border-radius: 999px; border: 0; background: #3d6be0; color: #fff; font: inherit; cursor: pointer; }
        .toolbar span { color: #666; font-size: 9.5pt; margin-right: auto; }
        h1 { font-size: 16pt; margin: 0 0 2px; }
        .muted { color: #666; }
        .meta { margin: 0 0 14px; }
        .address { margin-top: 14px; }
        .address h2 { font-size: 12.5pt; margin: 0 0 6px; padding: 4px 8px; background: #eef1f8; border-left: 4px solid #3d6be0; break-after: avoid; }
        .report { border: 1px solid #d5d9e4; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; break-inside: avoid; page-break-inside: avoid; }
        .report-head { display: flex; gap: 12px; flex-wrap: wrap; font-weight: 600; margin-bottom: 6px; }
        .report-head .muted { font-weight: 400; }
        .report-head .date { margin-left: auto; font-weight: 400; color: #666; }
        .comment { white-space: pre-line; margin: 0 0 8px; }
        table.fields { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        table.fields td { padding: 2px 6px 2px 0; vertical-align: top; }
        table.fields td.label { color: #666; width: 42%; }
        .images { display: flex; gap: 10px; flex-wrap: wrap; }
        .images figure { margin: 0; text-align: center; font-size: 8.5pt; color: #666; }
        .images img { display: block; height: 55mm; max-width: 60mm; object-fit: contain; border: 1px solid #ccd; }
        .images img.signature { height: 25mm; max-width: 80mm; }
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
        <h1>Hoolduse aruanne</h1>
        <p class="meta muted">
            Koostatud {{ now()->format('d.m.Y H:i') }}
            @if(! $single)
                · Kirjeid: {{ $items->count() }} · {{ $stateLabel }}
                @if($filters['kind'])· {{ \App\Models\MaintenanceRequest::KINDS[$filters['kind']] }}@endif
                @if($filters['from'] || $filters['to'])· periood {{ $filters['from'] ? date('d.m.Y', strtotime($filters['from'])) : '…' }} – {{ $filters['to'] ? date('d.m.Y', strtotime($filters['to'])) : '…' }}@endif
            @endif
        </p>

        @forelse($addresses as $group)
            <section class="address">
                <h2>{{ $group->first()->address }}</h2>
                @foreach($group as $item)
                    <div class="report">
                        <div class="report-head">
                            <span>Korter {{ $item->apartment ?: '—' }}</span>
                            <span>{{ $item->kindLabel() }}@if($item->actionLabel()) — {{ $item->actionLabel() }}@endif</span>
                            @if($item->qr_id)<span class="muted">QR: {{ $item->qr_id }}</span>@endif
                            @if($item->installer)<span class="muted">Paigaldaja: {{ $item->installer }}</span>@endif
                            <span class="muted">{{ $item->done_at ? 'Tehtud ' . $item->done_at->format('d.m.Y') : 'Avatud' }}</span>
                            <span class="date">{{ $item->created_at?->format('d.m.Y H:i') }}</span>
                        </div>

                        @if($item->comment)<p class="comment">{{ $item->comment }}</p>@endif

                        @if($fields = $item->fields())
                            <table class="fields">
                                @foreach($fields as [$label, $value])
                                    <tr><td class="label">{{ $label }}</td><td>{{ $value }}</td></tr>
                                @endforeach
                            </table>
                        @endif

                        <div class="images">
                            @foreach(['photo_before' => 'Foto enne', 'photo_after' => $item->photo_before ? 'Foto pärast' : 'Foto'] as $file => $label)
                                @if($item->{$file})
                                    <figure>
                                        <img src="{{ route('maintenance.file', [$item->id, $file]) }}" alt="{{ $label }}">
                                        {{ $label }}
                                    </figure>
                                @endif
                            @endforeach
                            @if($signed = $item->signatureSource())
                                <figure>
                                    <img src="{{ route('maintenance.file', [$signed->id, 'signature']) }}" alt="Allkiri" class="signature">
                                    {{ $item->hasSharedSignature() ? 'Allkiri (korteri, ' . $signed->created_at?->format('d.m.Y') . ')' : 'Allkiri' }}
                                </figure>
                            @endif
                        </div>
                    </div>
                @endforeach
            </section>
        @empty
            <p class="muted">Kirjeid pole.</p>
        @endforelse
    </div>

    <script>
        // Печать после загрузки всех фото, иначе в PDF попадут пустые рамки
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
    </script>
</body>
</html>
