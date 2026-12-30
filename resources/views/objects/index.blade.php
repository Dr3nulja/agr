@extends('layouts.app')

@section('title', 'Objektid - AGR')

@section('extra-styles')
    <style>
        .ob-head { display: flex; align-items: flex-end; gap: 24px; margin-bottom: 14px; }
        .ob-head h1 { margin: 0; font-size: 1.75rem; font-weight: 600; letter-spacing: -0.01em; line-height: 1.25; }
        .ob-head p { margin: 2px 0 0; color: var(--text-muted); font-size: 0.88rem; }
        .ob-title { flex: 1; min-width: 0; }

        .ob-progress { width: 404px; max-width: 100%; padding: 12px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; font-size: 0.82rem; }
        .ob-progress-top { display: flex; justify-content: space-between; gap: 12px; font-weight: 500; }
        .ob-mono, .ob-progress-top span:last-child { font-family: 'IBM Plex Mono', ui-monospace, monospace; font-weight: 500; }
        .ob-bar { display: flex; height: 8px; margin: 9px 0; border-radius: 4px; background: #e5e8ef; overflow: hidden; }
        .ob-bar i { display: block; }
        .ob-legend { display: flex; flex-wrap: wrap; gap: 4px 14px; }
        .ob-legend a { display: inline-flex; align-items: center; gap: 6px; color: var(--text-muted); text-decoration: none; font-size: 0.78rem; }
        .ob-legend a:hover, .ob-legend a[aria-current] { color: var(--text); text-decoration: underline; }
        .ob-legend i { width: 8px; height: 8px; border-radius: 2px; }

        .ob-new { flex: none; padding: 12px 20px; border-radius: 999px; background: var(--brand); color: white; font-size: 0.88rem; font-weight: 600; text-decoration: none; white-space: nowrap; }
        .ob-new:hover { filter: brightness(0.93); }

        .ob-tabs { display: flex; gap: 4px; margin-bottom: 16px; border-bottom: 2px solid var(--border); overflow-x: auto; overflow-y: hidden; scrollbar-width: none; }
        .ob-tabs::-webkit-scrollbar { display: none; }
        .ob-tabs a { flex: none; padding: 10px 14px; margin-bottom: 0; border-bottom: 2px solid transparent; color: var(--text-muted); font-size: 0.88rem; font-weight: 500; text-decoration: none; white-space: nowrap; }
        .ob-tabs a:hover { color: var(--text); }
        .ob-tabs a[aria-current] { color: var(--text); font-weight: 600; border-bottom-color: var(--brand); }
        .ob-tabs b { font-family: 'IBM Plex Mono', ui-monospace, monospace; font-weight: 500; }
        .ob-tabs b.is-warn { color: #a85b08; }
        .ob-tabs b.is-bad { color: #c02631; }

        .ob-filters { display: flex; align-items: center; gap: 10px; margin-bottom: 16px; }
        .ob-search { position: relative; flex: 1; min-width: 180px; }
        .ob-search svg { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none; }
        .ob-search input, .ob-filters select { height: 42px; border: 1px solid var(--border); border-radius: 11px; background: var(--surface); color: var(--text); font: inherit; font-size: 0.86rem; }
        .ob-search input { width: 100%; padding: 0 14px 0 38px; }
        .ob-filters select { padding: 0 10px; cursor: pointer; }
        .ob-search input:focus-visible, .ob-filters select:focus-visible { outline: 2px solid var(--brand); outline-offset: 1px; }
        .ob-managers { display: inline-flex; gap: 2px; height: 42px; padding: 4px; border: 1px solid var(--border); border-radius: 11px; background: var(--surface); }
        .ob-managers label { position: relative; display: inline-flex; align-items: center; padding: 0 10px; border-radius: 8px; color: var(--text-muted); font-size: 0.82rem; font-weight: 500; cursor: pointer; }
        .ob-managers label:hover { color: var(--text); }
        .ob-managers input { position: absolute; opacity: 0; width: 100%; height: 100%; inset: 0; margin: 0; cursor: pointer; }
        .ob-managers label:has(input:checked) { background: var(--brand-soft); color: var(--brand-text); }
        .ob-managers label:has(input:focus-visible) { outline: 2px solid var(--brand); }
        .ob-reset { padding: 8px 6px; color: var(--brand-text); font-size: 0.82rem; font-weight: 500; text-decoration: none; white-space: nowrap; }
        .ob-reset:hover { text-decoration: underline; }

        .ob-card { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; }
        .ob-table { width: 100%; border-collapse: separate; border-spacing: 0; table-layout: fixed; }
        .ob-table th { padding: 13px 12px; background: var(--bg); border-bottom: 1px solid var(--border); color: var(--text-muted); font-size: 0.78rem; font-weight: 500; text-align: left; white-space: nowrap; }
        .ob-table th:first-child { border-top-left-radius: 13px; }
        .ob-table th:last-child { border-top-right-radius: 13px; }
        .ob-table td { height: 58px; padding: 8px 12px; border-bottom: 1px solid var(--border); font-size: 0.88rem; }
        .ob-table tbody tr:last-child td { border-bottom: 0; }
        .ob-table tbody tr:hover td { background: oklch(0.985 0.006 254); }
        .ob-table tbody tr:last-child:hover td:first-child { border-bottom-left-radius: 13px; }
        .ob-table tbody tr:last-child:hover td:last-child { border-bottom-right-radius: 13px; }
        .ob-table tbody tr:has(.ob-check:checked) td { background: oklch(0.965 0.02 254); }
        .ob-table th.ob-pick, .ob-table td.ob-pick { width: 56px; padding-left: 20px; }
        .ob-table input[type="checkbox"] { width: 16px; height: 16px; margin: 0; vertical-align: middle; accent-color: var(--brand); cursor: pointer; }
        .ob-table .ob-devices { text-align: right; padding-right: 22px; }
        .ob-table td.ob-devices { font-family: 'IBM Plex Mono', ui-monospace, monospace; }
        .ob-table td.ob-actions { padding-right: 16px; text-align: right; }

        .ob-name a { display: block; color: var(--text); text-decoration: none; }
        .ob-name strong, .ob-name span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ob-name strong { font-weight: 500; font-size: 0.9rem; }
        .ob-name span { margin-top: 2px; color: var(--text-muted); font-size: 0.77rem; }
        .ob-name a:hover strong { color: var(--brand-text); }

        .ob-age { white-space: nowrap; }
        .ob-age::before { content: ''; display: inline-block; width: 8px; height: 8px; margin-right: 7px; border-radius: 50%; background: #109f5d; }
        .ob-age.is-warn { color: #9a5206; }
        .ob-age.is-warn::before { background: #e8891c; }
        .ob-age.is-bad { color: #b8212c; }
        .ob-age.is-bad::before { background: #d92d2d; }
        .ob-system { white-space: nowrap; }
        .ob-kinds { font-size: 0.78rem; }

        .ob-pill { display: inline-block; padding: 3px 10px; border-radius: 999px; background: #ebeef5; color: #5b6170; font-size: 0.78rem; font-weight: 500; white-space: nowrap; }
        .ob-pill.is-done { background: #caf8db; color: #0c5f36; }
        .ob-pill.is-water { background: #cdeafe; color: #0b4f85; }
        .ob-tag { display: inline-block; margin: 1px 2px 1px 0; padding: 3px 8px; border-radius: 6px; font-size: 0.78rem; font-weight: 500; white-space: nowrap; }
        .ob-tag.is-error { background: #ffe1de; color: #a11d26; }
        .ob-tag.is-water { background: #dcefff; color: #0b4f85; }
        .ob-tag.is-heat { background: #ffecc4; color: #7d4a05; }

        .ob-table tr.is-off .ob-name strong, .ob-table tr.is-off td { color: var(--text-muted); }

        .ob-bulk { position: sticky; bottom: 16px; z-index: 50; display: flex; align-items: center; gap: 8px; margin-top: 16px; padding: 10px 16px; border-radius: 12px; background: #1b1f2a; color: white; font-size: 0.86rem; box-shadow: 0 10px 30px -10px rgba(15, 23, 42, 0.5); }
        .ob-bulk[hidden] { display: none; }
        .ob-bulk strong { flex: 1; font-weight: 600; }
        .ob-bulk button { padding: 9px 15px; border-radius: 999px; border: 1px solid transparent; background: none; color: white; font: inherit; font-size: 0.82rem; font-weight: 500; cursor: pointer; }
        .ob-bulk button.is-main { background: #0b8a4c; font-weight: 600; }
        .ob-bulk button.is-line { border-color: #4b5163; }
        .ob-bulk button:hover { filter: brightness(1.12); background-color: #2b3040; }
        .ob-bulk button.is-main:hover { background: #0b8a4c; }

        .action-menu {
            position: relative;
            display: inline-block;
        }

        .menu-btn {
            background: var(--bg);
            border: 1px solid var(--border);
            padding: 6px 10px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.2s;
            color: var(--text-muted);
        }

        .menu-btn:hover {
            background: var(--border);
            color: var(--text);
        }

        .menu-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
            min-width: 240px;
            z-index: 9999;
            display: none;
            margin-top: 4px;
        }

        .menu-dropdown.above {
            top: auto;
            bottom: 100%;
            margin-top: 0;
            margin-bottom: 4px;
        }

        .menu-dropdown.active {
            display: block;
        }

        .menu-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            color: var(--text-muted);
            text-decoration: none;
            cursor: pointer;
            border: none;
            background: none;
            width: 100%;
            text-align: left;
            font-family: inherit;
            font-size: 0.86rem;
            white-space: nowrap;
            transition: all 0.2s;
            border-bottom: 1px solid var(--border);
        }

        .menu-item:last-child {
            border-bottom: none;
        }

        .menu-item:hover {
            background: var(--bg);
            color: var(--primary);
        }

        .menu-item.delete:hover {
            background: #fee2e2;
            color: var(--danger);
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

        .empty-icon {
            font-size: 3rem;
            margin-bottom: 12px;
        }

        .load-more {
            padding: 16px;
            text-align: center;
            border-top: 1px solid var(--border);
        }

        .load-more-btn {
            padding: 8px 18px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: var(--bg);
            color: var(--text);
            font: inherit;
            cursor: pointer;
        }

        .load-more-btn:hover {
            background: var(--border);
        }

        .load-more-btn:disabled {
            cursor: default;
            opacity: 0.6;
        }


        .ob-card .menu-btn { width: 36px; height: 36px; padding: 0; border-radius: 10px; background: var(--surface); color: var(--text); }
        .ob-card .menu-dropdown { text-align: left; }

        @media (max-width: 1000px) {
            .ob-filters { flex-wrap: wrap; }
            .ob-search { flex-basis: 100%; }
        }

        /* Телефон и узкий экран: строки — карточки, без прокрутки вбок */
        @media (max-width: 860px) {
            .ob-head { flex-wrap: wrap; align-items: center; gap: 12px; }
            .ob-head h1 { font-size: 1.4rem; }
            .ob-progress { order: 3; width: 100%; }
            .ob-new { padding: 10px 16px; }
            .ob-tabs a { padding: 9px 11px; }
            .ob-filters { gap: 8px; margin-bottom: 12px; }
            .ob-filters select { flex: 1 1 0; min-width: 0; padding: 0 6px; }
            .ob-managers { flex: 1 1 100%; }
            .ob-managers label { flex: 1; justify-content: center; }
            .ob-reset { flex-basis: 100%; text-align: center; padding: 2px; }

            .ob-card { border: 0; background: none; }
            .ob-table, .ob-table tbody { display: block; }
            .ob-table thead { display: none; }
            .ob-table tbody tr { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-bottom: 8px; padding: 12px; background: var(--surface); border: 1px solid var(--border); border-radius: 14px; }
            .ob-table tbody tr:has(.ob-check:checked) { background: oklch(0.965 0.02 254); }
            .ob-table td, .ob-table tbody tr td.ob-pick, .ob-table td.ob-actions, .ob-table .ob-devices { width: auto; height: auto; padding: 0; border: 0; font-size: 0.8rem; background: none !important; }
            .ob-table .ob-pick { order: 1; }
            .ob-table .ob-name { order: 2; flex: 1 1 0; min-width: 0; }
            .ob-table .ob-actions { order: 3; }
            .ob-table tbody tr::after { content: ''; order: 4; flex-basis: 100%; height: 0; }
            .ob-table .ob-link { order: 5; }
            .ob-table .ob-system { order: 6; color: var(--text-muted); }
            .ob-table .ob-devices { order: 7; color: var(--text-muted); }
            .ob-table .ob-devices::after { content: ' seadet'; font-family: 'Sora', system-ui, sans-serif; }
            .ob-table .ob-state { order: 8; }
            .ob-table .ob-errors { order: 9; }
            .ob-table tr.is-off .ob-link, .ob-table tr.is-off .ob-errors { display: none; }
            .ob-table .ob-check { width: 20px; height: 20px; }

            .ob-bulk { bottom: 8px; flex-wrap: wrap; padding: 10px 12px; }
            .ob-bulk strong { flex-basis: 100%; }
        }
    </style>
@endsection

@php
    $isAdmin = session('user')->role == 1;
    $filters = array_filter(request()->only(['search', 'company', 'dtype', 'manager']), fn ($value) => $value !== null && $value !== '' && $value !== []);
    $tabUrl = fn (string $name) => route('objects.index', $filters + ($name === 'all' ? [] : ['tab' => $name]));
    $share = fn (int $count) => $summary['all'] ? round($count / $summary['all'] * 100, 2) : 0;
@endphp

@section('content')
    <div class="ob-head">
        <div class="ob-title">
            <h1>Objektid</h1>
            <p>{{ $objects->total() }} objekti · näidatakse <span id="shownCount">{{ $objects->count() }}</span></p>
        </div>

        <div class="ob-progress">
            <div class="ob-progress-top"><span>{{ $month }} esitamine</span><span>{{ $summary['submitted'] }} / {{ $summary['all'] }}</span></div>
            <div class="ob-bar" aria-hidden="true">
                <i style="width: {{ $share($summary['submitted']) }}%; background: #109f5d;"></i>
                <i style="width: {{ $share($summary['water']) }}%; background: #2698de;"></i>
            </div>
            <div class="ob-legend">
                <a href="{{ $tabUrl('submitted') }}" @if($tab === 'submitted') aria-current="page" @endif><i style="background: #109f5d;"></i>Kõik {{ $summary['submitted'] }}</a>
                <a href="{{ $tabUrl('water') }}" @if($tab === 'water') aria-current="page" @endif><i style="background: #2698de;"></i>Vesi {{ $summary['water'] }}</a>
                <a href="{{ $tabUrl('unsubmitted') }}" @if($tab === 'unsubmitted') aria-current="page" @endif><i style="background: #c9cdd8;"></i>Esitamata {{ $summary['unsubmitted'] }}</a>
            </div>
        </div>

        @if($isAdmin)
            <a href="{{ route('objects.create') }}" class="ob-new">+ Lisa objekt</a>
        @endif
    </div>

    <nav class="ob-tabs" aria-label="Objektide vaated">
        @foreach(['all' => 'Kõik', 'active' => 'Aktiivsed', 'offline' => 'Ühenduseta', 'errors' => 'Vigadega', 'unsubmitted' => 'Esitamata', 'inactive' => 'Mitteaktiivsed'] as $name => $label)
            <a href="{{ $tabUrl($name) }}" @if($tab === $name) aria-current="page" @endif>{{ $label }} <b class="{{ $summary[$name] ? ['offline' => 'is-warn', 'errors' => 'is-bad'][$name] ?? '' : '' }}">{{ $summary[$name] }}</b></a>
        @endforeach
    </nav>

    {{-- Списки и менеджеры применяются сразу, поиск — по Enter --}}
    <form method="get" action="{{ route('objects.index') }}" class="ob-filters" id="filterForm">
        @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <div class="ob-search">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
            <input type="search" name="search" placeholder="Otsi aadressi, linna või ID-d" aria-label="Otsi aadressi, linna või ID-d" value="{{ request('search') }}">
        </div>
        <select name="company" aria-label="Paigaldaja">
            <option value="">Paigaldaja: kõik</option>
            @foreach($companyOptions as $company => $companyLabel)
                <option value="{{ $company }}" @selected((string) request('company') === (string) $company)>Paigaldaja: {{ $companyLabel }}</option>
            @endforeach
        </select>
        <select name="dtype" aria-label="Süsteem">
            <option value="">Süsteem: kõik</option>
            @foreach(\App\Models\AgrObject::SYSTEMS as $dtype => $system)
                <option value="{{ $dtype }}" @selected((string) request('dtype') === (string) $dtype)>Süsteem: {{ $system }}</option>
            @endforeach
        </select>
        <div class="ob-managers" role="group" aria-label="Haldur">
            @foreach(\App\Models\AgrObject::MANAGERS as $managerId => $managerName)
                <label><input type="checkbox" name="manager[]" value="{{ $managerId }}" @checked(in_array($managerId, $managers, true))>{{ $managerName }}</label>
            @endforeach
        </div>
        @if($filters !== [])
            <a href="{{ route('objects.index', $tab === 'all' ? [] : ['tab' => $tab]) }}" class="ob-reset">Lähtesta filtrid</a>
        @endif
    </form>

    @include('partials.flash')

    @if($objects->count() > 0)
        <div class="ob-card">
            <table class="ob-table">
                <thead>
                    <tr>
                        @if($isAdmin)
                            <th class="ob-pick"><input type="checkbox" id="pickAll" aria-label="Vali kõik nähtavad"></th>
                        @endif
                        <th>Objekt</th>
                        <th style="width: 15%;">Ühendus</th>
                        <th style="width: 12%;">Süsteem</th>
                        <th style="width: 8%;" class="ob-devices">Seadmeid</th>
                        <th style="width: 13%;">Esitamine</th>
                        <th style="width: 16%;">Vead</th>
                        <th style="width: 64px;"></th>
                    </tr>
                </thead>
                <tbody id="objectRows">
                    @include('objects._rows', ['objects' => $objects])
                </tbody>
            </table>

            {{-- Один длинный список: следующая порция подгружается при прокрутке до конца --}}
            <div class="load-more" id="loadMore" data-next="{{ $objects->nextPageUrl() }}" @if(! $objects->hasMorePages()) hidden @endif>
                <button type="button" class="load-more-btn" id="loadMoreBtn">Näita veel</button>
            </div>
        </div>

        @if($isAdmin)
            <form method="post" class="ob-bulk" id="bulkBar" hidden>
                @csrf
                <span id="bulkIds" hidden></span>
                <strong aria-live="polite">Valitud <span id="bulkCount">0</span></strong>
                <button type="submit" class="is-main" formaction="{{ route('objects.bulk-check') }}" data-confirm>Märgi esitatuks</button>
                <button type="submit" class="is-line" formaction="{{ route('objects.bulk-export') }}">Eksport</button>
                <button type="button" id="bulkClear">Tühista</button>
            </form>
        @endif
    @else
        <div class="empty-state">
            <div class="empty-icon">📭</div>
            <h3>Objekte ei leitud</h3>
            <p>Muuda filtreid või lisa uus objekt</p>
        </div>
    @endif

    <script>
        function toggleMenu(btn) {
            const menu = btn.nextElementSibling;
            const wasActive = menu.classList.contains('active');

            document.querySelectorAll('.menu-dropdown.active').forEach(m => {
                m.classList.remove('active');
                m.classList.remove('above');
            });

            if (!wasActive) {
                menu.classList.add('active');
                const buttonRect = btn.getBoundingClientRect();
                const menuRect = menu.getBoundingClientRect();
                const availableBelow = window.innerHeight - buttonRect.bottom;
                const availableAbove = buttonRect.top;

                if (availableBelow < menuRect.height && availableAbove > menuRect.height) {
                    menu.classList.add('above');
                }
            }
        }

        // Close menu when clicking outside
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.action-menu')) {
                document.querySelectorAll('.menu-dropdown.active').forEach(m => {
                    m.classList.remove('active');
                });
            }
        });

        // Бесконечный список: когда низ таблицы виден — догружаем следующую страницу
        (function () {
            const box = document.getElementById('loadMore');
            if (!box) return;
            const btn = document.getElementById('loadMoreBtn');
            const rows = document.getElementById('objectRows');
            const shown = document.getElementById('shownCount');
            let inflight = null;

            // Возвращает true, если порция загрузилась
            function loadMore() {
                if (inflight) return inflight;
                if (!box.dataset.next) return Promise.resolve(false);
                inflight = fetchNext().finally(() => { inflight = null; });
                return inflight;
            }

            async function fetchNext() {
                const next = box.dataset.next;
                let ok = false;
                btn.disabled = true;
                btn.textContent = 'Laen…';
                try {
                    const response = await fetch(next, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    const data = await response.json();
                    rows.insertAdjacentHTML('beforeend', data.html);
                    if (window.updatePicked) window.updatePicked();
                    shown.textContent = rows.querySelectorAll(':scope > tr').length;
                    box.dataset.next = data.next || '';
                    box.hidden = !data.next;
                    btn.textContent = 'Näita veel';
                    ok = true;
                } catch (e) {
                    btn.textContent = 'Laadimine ebaõnnestus — proovi uuesti';
                } finally {
                    btn.disabled = false;
                }
                return ok;
            }

            // Экран высокий и низ всё ещё виден — грузим дальше
            function loadWhileVisible() {
                if (restoring) return;
                loadMore().then(ok => {
                    if (ok && box.dataset.next && box.getBoundingClientRect().top < window.innerHeight + 400) loadWhileVisible();
                });
            }

            // При возврате на список подгружаем столько же строк, сколько было, — потом layout вернёт прокрутку
            let restoring = false;
            window.listState = {
                save: () => ({ rows: rows.querySelectorAll(':scope > tr').length }),
                restore: async state => {
                    restoring = true;
                    try {
                        while ((state.rows || 0) > rows.querySelectorAll(':scope > tr').length && box.dataset.next) {
                            if (!(await loadMore())) break;
                        }
                    } finally {
                        restoring = false;
                    }
                },
            };

            btn.addEventListener('click', () => loadMore());
            if ('IntersectionObserver' in window) {
                new IntersectionObserver(entries => {
                    if (entries.some(entry => entry.isIntersecting)) loadWhileVisible();
                }, { rootMargin: '400px' }).observe(box);
            }
        })();

        // Фильтры применяются сразу после выбора
        document.getElementById('filterForm').addEventListener('change', function (event) {
            if (event.target.name !== 'search') this.requestSubmit();
        });
        // Пустые поля в адрес не пишем
        document.getElementById('filterForm').addEventListener('formdata', function (event) {
            [...event.formData.entries()].forEach(([name, value]) => { if (value === '') event.formData.delete(name); });
        });

        // Выбор строк галочками и действия с выбранными
        (function () {
            const bar = document.getElementById('bulkBar');
            const all = document.getElementById('pickAll');
            const rows = document.getElementById('objectRows');
            if (!bar) return;
            const boxes = () => [...rows.querySelectorAll('.ob-check')];
            const picked = () => boxes().filter(box => box.checked);

            window.updatePicked = function () {
                const count = picked().length;
                bar.hidden = count === 0;
                document.getElementById('bulkCount').textContent = count + (count === 1 ? ' objekt' : ' objekti');
                all.checked = count > 0 && count === boxes().length;
                all.indeterminate = count > 0 && !all.checked;
            };

            rows.addEventListener('change', window.updatePicked);
            all.addEventListener('change', () => {
                boxes().forEach(box => { box.checked = all.checked; });
                window.updatePicked();
            });
            document.getElementById('bulkClear').addEventListener('click', () => {
                boxes().forEach(box => { box.checked = false; });
                window.updatePicked();
            });
            bar.addEventListener('submit', event => {
                const ids = picked().map(box => box.value);
                if (event.submitter && event.submitter.hasAttribute('data-confirm')
                    && !confirm('Märkida järgmine samm (vesi / kõik) esitatuks: ' + document.getElementById('bulkCount').textContent + '?')) {
                    event.preventDefault();
                    return;
                }
                const holder = document.getElementById('bulkIds');
                holder.textContent = '';
                ids.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'ids[]';
                    input.value = id;
                    holder.append(input);
                });
            });
            // После «Назад» браузер может вернуть отмеченные галочки
            window.addEventListener('pageshow', window.updatePicked);
        })();

        function deleteObject(id) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = `/objects/${id}`;
            form.innerHTML = `@csrf @method('DELETE')`;
            document.body.appendChild(form);
            form.submit();
        }
    </script>
@endsection