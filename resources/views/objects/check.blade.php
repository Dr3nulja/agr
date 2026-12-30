@extends('layouts.app')

@section('title', 'Esitatud näidud - AGR')

@section('extra-styles')
    <style>
        .card { padding: 22px 24px; border-radius: 18px; background: var(--surface); box-shadow: 0 2px 10px -2px oklch(0 0 0 / 0.06); margin-bottom: 20px; }
        h2 { margin: 0 0 4px; font-weight: 500; }
        .meta { color: var(--text-muted); font-size: 0.9rem; }
        .btn-secondary { display: inline-block; padding: 8px 16px; border-radius: 999px; background: var(--bg); color: var(--text); border: 1px solid var(--border); text-decoration: none; font-size: 0.88rem; }
        .ck-wrap { overflow-x: auto; }
        .ck-table { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
        .ck-table th, .ck-table td { padding: 8px 10px; border-bottom: 1px solid var(--border); text-align: left; white-space: nowrap; }
        .ck-table th { color: var(--text-muted); font-weight: 500; font-size: 0.8rem; }
        .ck-table .num { text-align: right; font-variant-numeric: tabular-nums; }
    </style>
@endsection

@section('content')
    <div class="card">
        <div style="display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
            <div>
                <h2>{{ $check->step === 'heat' ? '🔥 Soojus' : '💧 Vesi' }} — esitatud näidud</h2>
                <div class="meta">{{ $object->address }}, {{ $object->City }} · {{ date('d.m.Y H:i', strtotime($check->created_at)) }}@if($check->user) · {{ $check->user }}@endif</div>
                <div class="meta">{{ $check->sent_to ? 'Aruanne saadetud: ' . $check->sent_to : 'Märgitud ilma saatmata' }}</div>
            </div>
            <a href="{{ route('objects.show', $object->id) }}" class="btn-secondary" style="align-self: flex-start;" data-back>← Objekt</a>
        </div>
    </div>

    <div class="card">
        <p class="meta" style="margin-top: 0;">Näidud on salvestatud esitamise hetkel. Hilisemad andmed ja parandused neid ei muuda.</p>
        @if($devices === [])
            <div class="meta">Seadmeid polnud.</div>
        @else
            <div class="ck-wrap">
                <table class="ck-table">
                    <thead>
                        <tr><th>Korter</th><th>Seadme nr</th><th>Tüüp</th><th class="num">Kuu lõppnäit</th><th class="num">Kuu algnäit</th><th class="num">Viimane näit</th><th>Näidu kuupäev</th></tr>
                    </thead>
                    <tbody>
                        @foreach($devices as $device)
                            @php $format = fn ($value) => $value === null ? '—' : number_format($value, $device['scale'] > 1 ? 3 : 0, '.', ' '); @endphp
                            <tr>
                                <td>{{ $device['location'] ?: '—' }}</td>
                                <td>{{ $device['devid'] }}</td>
                                <td>{{ $device['type_label'] }}</td>
                                <td class="num">{{ $format($device['mvalue']) }}</td>
                                <td class="num">{{ $format($device['prev_value']) }}</td>
                                <td class="num">{{ $format($device['value']) }}</td>
                                <td>{{ $device['date'] ? date('d.m.Y H:i', strtotime($device['date'])) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
