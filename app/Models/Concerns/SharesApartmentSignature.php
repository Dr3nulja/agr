<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Подпись владельца — одна на квартиру (приложение 1.4+): монтажник просит её
 * у одного из приборов квартиры, остальные отчёты приходят без подписи.
 * Отчёт без своей подписи показывает подпись той же квартиры, ближайшую по времени.
 *
 * Ничего в базу не пишет: связь считается при показе.
 */
trait SharesApartmentSignature
{
    // Подпись квартиры действует ±7 дней от отчёта: один визит, в крайнем случае соседние дни
    public const SHARED_SIGNATURE_DAYS = 7;

    /**
     * Ключ квартиры, внутри которого подпись общая (объект или адрес Hooldus + квартира)
     */
    abstract public function apartmentSignatureKey(): ?string;

    /**
     * Ограничить запрос подписанных записей теми же объектами / адресами, что у $records
     */
    abstract protected static function scopeSignatureCandidates(Builder $query, Collection $records): void;

    /**
     * Запись, чья подпись показывается у этой: своя или подпись квартиры
     */
    public function signatureSource(): ?static
    {
        if ($this->signature) {
            return $this;
        }

        return $this->relationLoaded('apartmentSignature') ? $this->getRelation('apartmentSignature') : null;
    }

    /**
     * Подпись взята у другой записи той же квартиры
     */
    public function hasSharedSignature(): bool
    {
        $source = $this->signatureSource();

        return $source !== null && $source->getKey() !== $this->getKey();
    }

    /**
     * Найти подпись квартиры для записей без своей подписи (один запрос на всю пачку)
     */
    public static function attachApartmentSignatures(iterable $records): void
    {
        $unsigned = collect($records)
            ->filter(fn ($record) => ! $record->signature && $record->apartmentSignatureKey() !== null)
            ->values();

        if ($unsigned->isEmpty()) {
            return;
        }

        $limit = self::SHARED_SIGNATURE_DAYS * 86400;
        $times = $unsigned->map(fn ($record) => $record->created_at?->getTimestamp() ?? 0);

        $query = static::query()
            ->whereNotNull('signature')
            ->whereBetween('created_at', [
                date('Y-m-d H:i:s', $times->min() - $limit),
                date('Y-m-d H:i:s', $times->max() + $limit),
            ]);
        static::scopeSignatureCandidates($query, $unsigned);
        $signed = $query->get()->groupBy(fn ($record) => $record->apartmentSignatureKey());

        foreach ($unsigned as $record) {
            $time = $record->created_at?->getTimestamp() ?? 0;
            $nearest = $signed->get($record->apartmentSignatureKey(), collect())
                ->map(fn ($candidate) => [$candidate, abs(($candidate->created_at?->getTimestamp() ?? 0) - $time)])
                // Через неделю это уже другой визит (может, и другой хозяин) — чужую подпись не подставляем
                ->filter(fn ($pair) => $pair[1] <= $limit)
                ->sortBy(fn ($pair) => $pair[1])
                ->first()[0] ?? null;

            $record->setRelation('apartmentSignature', $nearest);
        }
    }

    protected static function normalizeSignatureApartment(?string $apartment): ?string
    {
        $apartment = mb_strtolower(preg_replace('/\s+/', '', (string) $apartment));

        return $apartment === '' ? null : $apartment;
    }
}
