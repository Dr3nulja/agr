@extends('layouts.app')

@section('title', 'Hooldus - AGR')

@php($isAdmin = session('user')->role == 1)

@section('extra-styles')
    <style>
        .card { padding: 24px 26px; border-radius: 18px; background: var(--surface); box-shadow: 0 2px 10px -2px oklch(0 0 0 / 0.06); margin-bottom: 20px; }
        h2 { margin-top: 0; color: var(--text); font-weight: 500; }
        .hint { color: var(--text-muted); margin-top: -6px; }
        .flash { padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; background: oklch(0.96 0.04 155); color: oklch(0.38 0.1 155); border: 1px solid oklch(0.88 0.07 155); }

        .mt-filters { display: flex; gap: 8px; flex-wrap: wrap; margin: 4px 0 16px; }
        .mt-chip { padding: 7px 14px; border-radius: 999px; border: 1px solid var(--border); background: var(--bg); color: var(--text); text-decoration: none; font-size: 0.9rem; }
        .mt-chip:hover { border-color: var(--primary); }
        .mt-chip.is-active { background: var(--primary); border-color: transparent; color: white; }
        .mt-sep { width: 1px; background: var(--border); margin: 0 4px; }

        .mt-report { display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin: 0 0 18px; }
        .mt-report label { display: grid; gap: 4px; font-size: 0.8rem; color: var(--text-muted); }
        .mt-report input { padding: 8px 12px; border: 1px solid var(--border); border-radius: 10px; background: var(--bg); color: var(--text); font: inherit; font-size: 0.9rem; }
        .mt-report .mt-chip { cursor: pointer; font-family: inherit; }

        .mt-table-wrap { overflow-x: auto; }
        .mt-table { width: 100%; border-collapse: collapse; }
        .mt-table th, .mt-table td { padding: 10px 12px; text-align: left; border-bottom: 1px solid var(--border); vertical-align: top; }
        .mt-table th { color: var(--text-muted); font-weight: 500; font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.03em; }
        .mt-table tr.is-done td { color: var(--text-muted); }
        .mt-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.82rem; font-weight: 500; white-space: nowrap; }
        .mt-badge-water { background: oklch(0.94 0.04 240); color: oklch(0.42 0.14 240); }
        .mt-badge-heat { background: oklch(0.95 0.06 50); color: oklch(0.48 0.15 40); }
        .mt-badge-seals { background: oklch(0.94 0.03 300); color: oklch(0.42 0.12 300); }
        .mt-badge-thermostat { background: oklch(0.95 0.05 150); color: oklch(0.42 0.12 150); }
        .mt-comment { white-space: pre-line; max-width: 420px; }
        .mt-muted { color: var(--text-muted); font-size: 0.85rem; }
        .mt-actions { white-space: nowrap; width: 1%; }
        .mt-actions form { display: inline; }
        .mt-btn { padding: 6px 12px; border: 1px solid var(--border); border-radius: 8px; background: var(--bg); color: var(--text); font: inherit; font-size: 0.85rem; cursor: pointer; }
        .mt-btn:hover { border-color: var(--primary); }
        .mt-btn-danger:hover { border-color: var(--danger); color: var(--danger); }
        .mt-empty { padding: 20px; text-align: center; background: var(--bg); border: 2px dashed var(--border); border-radius: 8px; color: var(--text-muted); }
        .mt-pagination { margin-top: 14px; display: flex; gap: 12px; align-items: center; }

        /* Форма Hooldus (приложение 1.2+): поля, фото и подпись под строкой */
        .mt-table tr:has(+ .mt-form-row) td { border-bottom: none; padding-bottom: 4px; }
        .mt-form-row td { padding-top: 0; }
        .mt-form > summary { cursor: pointer; color: var(--primary); font-size: 0.9rem; width: fit-content; }
        .mt-form-body { padding: 10px 0 4px; }
        .mt-images { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
        .mt-images figure { margin: 0; text-align: center; font-size: 0.8rem; color: var(--text-muted); }
        .mt-images img { display: block; height: 140px; border-radius: 8px; border: 1px solid var(--border); background: white; margin-bottom: 4px; }
        .mt-data { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 6px 16px; font-size: 0.9rem; margin: 0; }
        .mt-data dt { color: var(--text-muted); font-size: 0.78rem; }
        .mt-data dd { margin: 0 0 6px; word-break: break-word; }
    </style>
@endsection

@section('content')
    <div class="card">
        <h2>🔧 Hooldus</h2>
        <p class="hint">Hoolduse kirjed, mille paigaldajad on rakendusest saatnud. Avatud: {{ $openCount }}</p>

        @if(session('success'))
            <div class="flash">{{ session('success') }}</div>
        @endif

        <div class="mt-filters">
            @foreach($states as $value => $label)
                <a href="{{ route('maintenance.index', ['state' => $value] + $query) }}" class="mt-chip {{ $filters['state'] === $value ? 'is-active' : '' }}">{{ $label }}</a>
            @endforeach
            <span class="mt-sep"></span>
            <a href="{{ route('maintenance.index', \Illuminate\Support\Arr::except($query, 'kind')) }}" class="mt-chip {{ $filters['kind'] ? '' : 'is-active' }}">Kõik liigid</a>
            @foreach(\App\Models\MaintenanceRequest::KINDS as $value => $label)
                <a href="{{ route('maintenance.index', ['kind' => $value] + $query) }}" class="mt-chip {{ $filters['kind'] === $value ? 'is-active' : '' }}">{{ \App\Models\MaintenanceRequest::KIND_ICONS[$value] ?? '' }} {{ $label }}</a>
            @endforeach
        </div>

        <form method="get" action="{{ route('maintenance.index') }}" class="mt-report">
            <input type="hidden" name="state" value="{{ $filters['state'] }}">
            @if($filters['kind'])<input type="hidden" name="kind" value="{{ $filters['kind'] }}">@endif
            <label for="mtAddress">Aadress <input id="mtAddress" type="search" name="address" value="{{ $filters['address'] }}" placeholder="nt Narva mnt 5"></label>
            <label for="mtFrom">Alates <input id="mtFrom" type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label for="mtTo">Kuni <input id="mtTo" type="date" name="to" value="{{ $filters['to'] }}"></label>
            <button type="submit" class="mt-chip">Näita</button>
            @if($requests->total() > 0)
                <span class="mt-sep"></span>
                <a href="{{ route('maintenance.print', $query) }}" class="mt-chip" target="_blank">🖨 Aruanne PDF</a>
                <a href="{{ route('maintenance.xlsx', $query) }}" class="mt-chip">📥 Excel</a>
                <a href="{{ route('maintenance.xlsx', $query + ['photos' => 1]) }}" class="mt-chip">📥 Excel fotodega</a>
            @endif
        </form>

        @if($requests->isEmpty())
            <div class="mt-empty">Kirjeid pole</div>
        @else
            <div class="mt-table-wrap">
                <table class="mt-table">
                    <thead>
                        <tr>
                            <th>Aeg</th>
                            <th>Liik</th>
                            <th>Aadress</th>
                            <th>Kommentaar</th>
                            <th>Paigaldaja</th>
                            <th>Staatus</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($requests as $item)
                            <tr class="{{ $item->done_at ? 'is-done' : '' }}">
                                <td class="mt-muted">{{ $item->created_at?->format('d.m.Y H:i') }}</td>
                                <td><span class="mt-badge mt-badge-{{ $item->kind }}">{{ $item->kindIcon() }} {{ $item->kindLabel() }}</span></td>
                                <td>
                                    {{ $item->address }}
                                    @if($item->apartment || $item->qr_id || $item->action_type)
                                        <div class="mt-muted">
                                            {{ collect([
                                                $item->actionLabel(),
                                                $item->apartment ? 'Krt ' . $item->apartment : null,
                                                $item->qr_id ? 'QR: ' . $item->qr_id : null,
                                            ])->filter()->implode(' · ') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="mt-comment">{{ $item->comment ?? '—' }}</td>
                                <td>{{ $item->installer ?? '—' }}</td>
                                <td>
                                    @if($item->done_at)
                                        ✓ Tehtud <span class="mt-muted">{{ $item->done_at->format('d.m.Y') }}</span>
                                    @else
                                        Avatud
                                    @endif
                                </td>
                                <td class="mt-actions">
                                    <a href="{{ route('maintenance.print', ['id' => $item->id]) }}" class="mt-btn" style="text-decoration: none;" target="_blank" title="Selle kirje aruanne">🖨 PDF</a>
                                    @if($isAdmin)
                                        <form method="POST" action="{{ route('maintenance.done', $item->id) }}">
                                            @csrf
                                            <button type="submit" class="mt-btn">{{ $item->done_at ? 'Ava uuesti' : '✓ Tehtud' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('maintenance.destroy', $item->id) }}" onsubmit="return confirm('Kas kustutada kirje?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="mt-btn mt-btn-danger">Kustuta</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                            @if($item->hasForm())
                                <tr class="mt-form-row {{ $item->done_at ? 'is-done' : '' }}">
                                    <td colspan="7">
                                        <details class="mt-form">
                                            <summary>Vaata andmeid ja pilte</summary>
                                            <div class="mt-form-body">
                                                <div class="mt-images">
                                                    @foreach(['photo_before' => 'Foto enne', 'photo_after' => $item->photo_before ? 'Foto pärast' : 'Foto'] as $file => $label)
                                                        @if($item->{$file})
                                                            <figure>
                                                                <a href="{{ route('maintenance.file', [$item->id, $file]) }}" target="_blank">
                                                                    <img src="{{ route('maintenance.file', [$item->id, $file]) }}" alt="{{ $label }}" loading="lazy">
                                                                </a>
                                                                {{ $label }}
                                                            </figure>
                                                        @endif
                                                    @endforeach
                                                    @include('mobile-reports._signature', ['record' => $item, 'route' => 'maintenance.file'])
                                                </div>
                                                <dl class="mt-data">
                                                    @foreach($item->fields() as [$label, $value])
                                                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                                                    @endforeach
                                                </dl>
                                            </div>
                                        </details>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($requests->hasPages())
                <div class="mt-pagination">
                    @if(! $requests->onFirstPage())
                        <a href="{{ $requests->previousPageUrl() }}" class="mt-chip">&laquo; Eelmine</a>
                    @endif
                    <span class="mt-muted">Leht {{ $requests->currentPage() }} / {{ $requests->lastPage() }}</span>
                    @if($requests->hasMorePages())
                        <a href="{{ $requests->nextPageUrl() }}" class="mt-chip">Järgmine &raquo;</a>
                    @endif
                </div>
            @endif
        @endif
    </div>
@endsection
