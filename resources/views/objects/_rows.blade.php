@foreach($objects as $object)
    @php
        $isAdmin = session('user')->role == 1;
        $inactive = $object->status == 2;
        $stats = $object->stats;
        [$tone, $age] = \App\Models\AgrObject::connectionAge($object->session_age === null ? null : (int) $object->session_age);
        $state = $object->checkState();
        $subtitle = $object->listSubtitle();
        $hasErrors = ! $inactive && $stats['errors'] + $stats['water_errors'] + $stats['heat_errors'] > 0;
    @endphp
    <tr class="{{ $inactive ? 'is-off' : '' }}">
        @if($isAdmin)
            <td class="ob-pick"><input type="checkbox" class="ob-check" value="{{ $object->id }}" aria-label="Vali {{ $object->address }}"></td>
        @endif
        <td class="ob-name">
            <a href="{{ route('objects.show', $object->id) }}" title="{{ $subtitle }}&#10;Paigaldaja: {{ \App\Models\AgrObject::companyDisplayName($object->Company) }} · Haldur: {{ \App\Models\AgrObject::managerName($object->manager) }} · FW {{ $object->ver ?: '—' }}">
                <strong>{{ $object->address }}</strong>
                <span>{{ $subtitle }}</span>
            </a>
        </td>
        <td class="ob-link">
            @if($inactive)
                —
            @else
                <span class="ob-age is-{{ $tone }}" @if($object->lastSession) title="{{ $object->lastSession->format('d.m.Y H:i') }}" @endif>{{ $age }}</span>
            @endif
        </td>
        <td class="ob-system">
            {{ \App\Models\AgrObject::systemName($object->dtype) }}
            {{-- Капля / огонь — по приборам, которые реально стоят в доме, а не по марке --}}
            <span class="ob-kinds">@if($stats['water'])<span title="Vesi">💧</span>@endif @if($stats['heat'])<span title="Soojus">🔥</span>@endif</span>
        </td>
        <td class="ob-devices">{{ $stats['devices'] ?? ($object->Devqtty ?: 0) }}</td>
        <td class="ob-state">
            @if($state === \App\Models\AgrObject::CHECK_ALL)
                <span class="ob-pill is-done" title="{{ $object->selDate->format('d.m.Y') }}">Kõik esitatud</span>
            @elseif($state === \App\Models\AgrObject::CHECK_WATER)
                <span class="ob-pill is-water" title="{{ $object->water_checked_at->format('d.m.Y') }}">Vesi esitatud</span>
            @elseif($inactive)
                —
            @else
                <span class="ob-pill">Esitamata</span>
            @endif
        </td>
        <td class="ob-errors">
            @if($hasErrors)
                @if($stats['errors'])<span class="ob-tag is-error" title="Seadmed veaga">{{ $stats['errors'] }} viga</span>@endif
                @if($stats['water_errors'])<span class="ob-tag is-water" title="Veemõõtjad, mille andmed on vanemad kui 3 päeva või puuduvad">{{ $stats['water_errors'] }} vesi</span>@endif
                @if($stats['heat_errors'])<span class="ob-tag is-heat" title="Jaoturid, mille andmed on vanemad kui 3 päeva või puuduvad">{{ $stats['heat_errors'] }} soojus</span>@endif
            @else
                —
            @endif
        </td>
        <td class="ob-actions">
            @if($isAdmin)
                <div class="action-menu">
                    <button type="button" class="menu-btn" onclick="toggleMenu(this)" aria-label="Tegevused: {{ $object->address }}">⋯</button>
                    <div class="menu-dropdown">
                    @if(! $object->selDate)
                        {{-- Следующий чек: вода → тепло (или сразу «сдано всё», если в доме что-то одно) --}}
                        <form method="post" action="{{ route('objects.check', $object->id) }}" style="margin: 0; border-bottom: 1px solid var(--border);" onsubmit="return confirm('{{ $object->water_checked_at ? 'Märkida soojus esitatuks?' : 'Märkida järgmine samm (vesi / kõik) esitatuks?' }}');">
                            @csrf
                            <input type="hidden" name="from" value="list">
                            <button type="submit" class="menu-item" style="color: oklch(0.45 0.13 155);">
                                ✓ {{ $object->water_checked_at ? 'Märgi soojus esitatuks' : 'Märgi esitatuks' }}
                            </button>
                        </form>
                    @endif
                    @if($object->selDate || $object->water_checked_at)
                        <form method="post" action="{{ route('objects.uncheck', $object->id) }}" style="margin: 0; border-bottom: 1px solid var(--border);" onsubmit="return confirm('Eemaldada märked?');">
                            @csrf
                            <input type="hidden" name="from" value="list">
                            <button type="submit" class="menu-item">↩ Eemalda märked</button>
                        </form>
                    @endif
                    <a href="{{ route('objects.edit', $object->id) }}" class="menu-item">
                        ✏️ Muuda
                    </a>
                    <a href="{{ route('objects.soe', $object->id) }}" class="menu-item">
                        ⚙️ SOE
                    </a>
                    <a href="{{ route('readings.index', $object->id) }}" class="menu-item">
                        📈 Näidud
                    </a>
                    <a href="{{ route('objects.export.current', $object->id) }}" class="menu-item">
                        📥 Export Current Val XLSX
                    </a>
                    <a href="{{ route('objects.export.month_start', $object->id) }}" class="menu-item">
                        📥 Export Month Start
                    </a>
                    <a href="{{ route('objects.export.alokator', $object->id) }}" class="menu-item">
                        📥 Export Alokator XLSX
                    </a>
                    <a href="{{ route('objects.export.korto', $object->id) }}" class="menu-item">
                        📥 Export Korto CSV
                    </a>
                    <button class="menu-item delete" type="button" onclick="if(confirm('Kas kustutada objekt?')) { deleteObject({{ $object->id }}) }">
                        🗑️ Kustuta
                    </button>
                    </div>
                </div>
            @endif
        </td>
    </tr>
@endforeach
