{{--
    Подпись владельца: своя или общая подпись квартиры (приложение 1.4+ просит её один раз на квартиру).
    $record — MobileReport или MaintenanceRequest, $route — маршрут файла, $class — класс картинки,
    $caption — 'figcaption' или текст прямо в <figure>, как у соседних фото.
--}}
@if($signed = $record->signatureSource())
    @php($label = $record->hasSharedSignature() ? 'Allkiri (korteri, ' . $signed->created_at?->format('d.m.Y') . ')' : 'Allkiri')
    <figure>
        <a href="{{ route($route, [$signed->id, 'signature']) }}" target="_blank">
            <img src="{{ route($route, [$signed->id, 'signature']) }}" alt="Allkiri" loading="lazy" class="{{ $class ?? '' }}">
        </a>
        @if(($caption ?? null) === 'figcaption')
            <figcaption>{{ $label }}</figcaption>
        @else
            {{ $label }}
        @endif
    </figure>
@endif
