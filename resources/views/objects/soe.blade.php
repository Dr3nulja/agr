@extends('layouts.app')

@section('title', 'SOE seaded - AGR')

@section('extra-styles')
    <style>
        .card { padding: 24px; border-radius: 18px; background: var(--surface); box-shadow: 0 2px 10px -2px oklch(0 0 0 / 0.06); margin-bottom: 24px; }
        .meta { color: var(--text-muted); margin: 4px 0 0; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 20px; }
        .field { display: grid; gap: 8px; }
        .field label { font-weight: 500; color: var(--text-muted); font-size: 0.9rem; }
        input, select {
            width: 100%; border: 1px solid var(--border); border-radius: 10px; padding: 10px 12px; font: inherit; background: var(--surface); color: var(--text); box-sizing: border-box;
        }
        .span-2 { grid-column: span 2; }
        .actions { margin-top: 20px; display: flex; gap: 12px; flex-wrap: wrap; }
        .btn {
            border: 0; border-radius: 999px; padding: 10px 18px; background: var(--primary-grad); color: #fff; font: inherit; font-weight: 500; cursor: pointer; text-decoration: none; transition: opacity 0.2s;
        }
        .btn:hover { opacity: 0.9; }
        .btn-secondary { background: var(--bg); color: var(--text); border: 1px solid var(--border); }
        .btn-secondary:hover { background: var(--border); }
        .toggle { display: flex; gap: 18px; flex-wrap: wrap; }
        .toggle label { font-weight: 500; color: var(--text); font-size: 0.9rem; }
        .errors { margin-bottom: 18px; padding: 14px 16px; border-radius: 10px; background: #fef2f2; color: var(--danger); }
        @media (max-width: 800px) { .grid { grid-template-columns: 1fr; } .span-2 { grid-column: auto; } }
    </style>
@endsection

@section('content')
    @if(session('error'))
        <div class="errors">{{ session('error') }}</div>
    @endif

    <div class="card">
        <h2>⚙️ SOE seaded</h2>
        <p class="meta">{{ $object['address'] }} / {{ $object['city'] }}</p>
        <div class="actions" style="margin-top: 12px;">
            <a class="btn btn-secondary" href="{{ route('objects.soe.flats', $object['id']) }}">🏢 Korterid ja radiaatorid</a>
            <a class="btn btn-secondary" href="{{ route('objects.show', $object['id']) }}">← Objekt</a>
        </div>

        @if ($errors->any())
            <div class="errors">{{ $errors->first() }}</div>
        @endif

        <form method="post" action="{{ route('objects.soe.save', $object['id']) }}">
            @csrf
            <div class="grid">
                <div class="field span-2">
                    <label for="m2_source">Kulude jaotus: m2 osa, %</label>
                    <input id="m2_source" name="m2_source" type="number" min="0" max="100" step="1" value="{{ old('m2_source', $settings['m2_source']) }}" required style="max-width: 160px;">
                    <p class="meta" style="margin: 0;">Ülejäänu jagatakse jaoturite järgi. 50 — pooleks, 100 — ainult m2, 0 — ainult jaoturid.</p>
                </div>

                <div class="field"><label for="kuludm2">m2 kulu</label><input id="kuludm2" name="kuludm2" type="number" min="0" value="{{ old('kuludm2', $settings['kuludm2']) }}"></div>
                <div class="field"><label for="lisamaks">Lisatasu ühe jaoturi kohta, €</label><input id="lisamaks" name="lisamaks" type="number" min="0" step="any" value="{{ old('lisamaks', $settings['lisamaks']) }}"></div>

                <div class="field span-2">
                    <label>Valikud</label>
                    <div class="toggle">
                        <label><input type="checkbox" name="lisamaksen" {{ old('lisamaksen', $settings['lisamaksen']) ? 'checked' : '' }}> Lisa lisatasu</label>
                        <label><input type="checkbox" name="eraldileht" {{ old('eraldileht', $settings['eraldileht']) ? 'checked' : '' }}> Eraldi leht</label>
                        <label><input type="checkbox" name="ParamKulu" {{ old('ParamKulu', $settings['ParamKulu']) ? 'checked' : '' }}> Parameetri kulu</label>
                        <label><input type="checkbox" name="AlgLopp" {{ old('AlgLopp', $settings['AlgLopp']) ? 'checked' : '' }}> Algus-/lõppnäidu režiim</label>
                    </div>
                    <p class="meta" style="margin: 0;">Lisatasu (jaoturite arv × tasu) lisandub korteri summale korteri lehel — selleks peab olema valitud ka „Eraldi leht“.</p>
                </div>

                <div class="field"><label>Käsk</label>
                    <select name="command">
                        <option value="0">Käsku pole</option>
                        <option value="1">Taaskäivita</option>
                        <option value="2">Laadi seadmete nimekiri uuesti</option>
                        <option value="3">Saada andmed mälust</option>
                    </select>
                </div>
            </div>

            <div class="actions">
                <button class="btn" type="submit">Salvesta</button>
                <a class="btn btn-secondary" href="{{ route('objects.show', $object['id']) }}">Tühista</a>
            </div>
        </form>
    </div>

    <div class="card">
        <h2>🧮 Kulude arvutus</h2>
        <p class="meta">Jagab kuu makse korterite vahel pindala ja jaoturite näitude järgi.</p>
        <form method="get" action="{{ route('objects.soe.report.xlsx', $object['id']) }}" id="soeCalcForm" style="display:flex; gap:16px; align-items:end; flex-wrap:wrap; margin-top:16px;">
            <div class="field">
                <label for="maks">Makse summa</label>
                <input id="maks" name="maks" type="number" step="0.01" min="0" required>
            </div>
            <div class="field">
                <label for="kuu">Kuu</label>
                <select id="kuu" name="kuu" required>
                    <option value="1">Jaanuar</option>
                    <option value="2">Veebruar</option>
                    <option value="3">Märts</option>
                    <option value="4">Aprill</option>
                    <option value="5">Mai</option>
                    <option value="6">Juuni</option>
                    <option value="7">Juuli</option>
                    <option value="8">August</option>
                    <option value="9">September</option>
                    <option value="10">Oktoober</option>
                    <option value="11">November</option>
                    <option value="12">Detsember</option>
                </select>
            </div>
            <button class="btn" type="submit">Arvuta (XLSX)</button>
            <button class="btn btn-secondary" type="submit" formaction="{{ route('objects.soe.report.csv', $object['id']) }}">Arvuta (CSV)</button>
        </form>
    </div>
@endsection
