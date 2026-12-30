<?php

namespace App\Services;

use App\Services\Legacy\LegacyObjectsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Показания водомеров и аллокаторов объекта: история (mlog_N), текущие
 * значения (lastdata_N), потребление по месяцам, ручные правки и фиксация месяца.
 * Значения наружу отдаются уже поделёнными на масштаб прибора (м3, деления).
 */
class ReadingsService
{
    public const KIND_WATER = 'water';
    public const KIND_HEAT = 'heat';

    public const KINDS = [
        self::KIND_WATER => 'Veemõõtjad',
        self::KIND_HEAT => 'Jaoturid',
    ];

    public function __construct(private LegacyObjectsService $legacy)
    {
    }

    public static function isWater(int $devtype): bool
    {
        return $devtype === 1 || $devtype === 2 || ($devtype >= 10 && $devtype < 30);
    }

    public static function isHeat(int $devtype): bool
    {
        return $devtype === 3 || ($devtype >= 30 && $devtype <= 39);
    }

    public static function kindOf(int $devtype): ?string
    {
        return match (true) {
            self::isWater($devtype) => self::KIND_WATER,
            self::isHeat($devtype) => self::KIND_HEAT,
            default => null,
        };
    }

    public static function typeLabel(int $devtype): string
    {
        return match (true) {
            $devtype === 1, $devtype >= 10 && $devtype < 20 => 'külm vesi',
            $devtype === 2, $devtype >= 20 && $devtype < 30 => 'soe vesi',
            self::isHeat($devtype) => 'jaotur',
            default => 'tüüp ' . $devtype,
        };
    }

    /**
     * Цвет прибора: 'cold' — külm vesi (синий), 'hot' — soe vesi (красный), 'heat' — jaotur (оранжевый), '' — прочее
     */
    public static function tone(int $devtype): string
    {
        return match (true) {
            $devtype === 1, $devtype >= 10 && $devtype < 20 => 'cold',
            $devtype === 2, $devtype >= 20 && $devtype < 30 => 'hot',
            self::isHeat($devtype) => 'heat',
            default => '',
        };
    }

    public function hasTables(int $objectId): bool
    {
        return Schema::hasTable('object_' . $objectId)
            && Schema::hasTable('lastdata_' . $objectId)
            && Schema::hasTable('mlog_' . $objectId);
    }

    /**
     * Какие приборы есть в доме: ['water' => bool, 'heat' => bool]
     */
    public function kinds(int $objectId): array
    {
        $kinds = [self::KIND_WATER => false, self::KIND_HEAT => false];

        if (! Schema::hasTable('object_' . $objectId)) {
            return $kinds;
        }

        foreach (DB::table('object_' . $objectId)->distinct()->pluck('devtype') as $devtype) {
            if ($kind = self::kindOf((int) $devtype)) {
                $kinds[$kind] = true;
            }
        }

        return $kinds;
    }

    /**
     * Водомеры и аллокаторы с текущими значениями.
     * $kind — 'water' | 'heat' | null (оба), $location — квартира или ''.
     */
    public function devices(int $objectId, ?string $kind = null, string $location = ''): array
    {
        if (! $this->hasTables($objectId)) {
            return [];
        }

        return DB::table('object_' . $objectId . ' as O')
            ->leftJoin('lastdata_' . $objectId . ' as L', 'O.devid', '=', 'L.devid')
            ->when($location !== '', fn ($query) => $query->where('O.location', $location))
            ->orderBy('O.id')
            ->get(['O.devid', 'O.location', 'O.devtype', 'L.date', 'L.value', 'L.mvalue', 'L.prevVal', 'L.error', 'L.errorDate'])
            ->map(function ($row) {
                $devtype = (int) $row->devtype;
                $scale = $this->legacy->deviceScale($devtype);

                return [
                    'devid' => (int) $row->devid,
                    'location' => (string) $row->location,
                    'devtype' => $devtype,
                    'kind' => self::kindOf($devtype),
                    'type_label' => self::typeLabel($devtype),
                    'scale' => $scale,
                    'date' => $row->date,
                    'value' => $row->value !== null ? $row->value / $scale : null,
                    'mvalue' => $row->mvalue !== null ? $row->mvalue / $scale : null,
                    'prev_value' => $row->prevVal !== null ? $row->prevVal / $scale : null,
                    'error' => $row->error !== null && (int) $row->error !== 0 ? (int) $row->error : null,
                    'error_date' => $row->errorDate,
                ];
            })
            ->filter(fn ($device) => $device['kind'] !== null && ($kind === null || $device['kind'] === $kind))
            ->sortBy(fn ($device) => sprintf('%08d%s|%010d', (int) $device['location'], $device['location'], $device['devid']))
            ->values()
            ->all();
    }

    public function locations(int $objectId): array
    {
        if (! Schema::hasTable('object_' . $objectId)) {
            return [];
        }

        return DB::table('object_' . $objectId)
            ->whereNotNull('location')
            ->where('location', '!=', '')
            ->distinct()
            ->pluck('location')
            ->sortBy(fn ($location) => sprintf('%08d%s', (int) $location, $location))
            ->values()
            ->all();
    }

    /**
     * Месяцы периода: ['2026-01', '2026-02', ...]
     */
    public static function periods(string $from, string $to): array
    {
        $periods = [];
        $month = Carbon::createFromFormat('Y-m-d', $from . '-01')->startOfMonth();
        $last = Carbon::createFromFormat('Y-m-d', $to . '-01')->startOfMonth();

        while ($month->lte($last) && count($periods) < 120) {
            $periods[] = $month->format('Y-m');
            $month->addMonth();
        }

        return $periods;
    }

    /**
     * Показание на конец каждого месяца (последняя запись mlog_N в месяце)
     * и потребление за месяц = показание месяца − показание прошлого месяца.
     * Если счётчик начался заново (аллокаторы в начале сезона), потребление = показание.
     *
     * @return array devid => [period => ['reading' => float, 'date' => string, 'consumption' => ?float]]
     */
    public function monthly(int $objectId, array $devices, string $from, string $to): array
    {
        if ($devices === [] || ! $this->hasTables($objectId)) {
            return [];
        }

        $table = 'mlog_' . $objectId;
        $start = Carbon::createFromFormat('Y-m-d', $from . '-01')->startOfMonth()->subMonth();
        $end = Carbon::createFromFormat('Y-m-d', $to . '-01')->startOfMonth()->addMonth();
        $scales = collect($devices)->pluck('scale', 'devid');

        $lastPerMonth = DB::table($table)
            ->select('devid', DB::raw('MAX(date) as max_date'))
            ->whereIn('devid', $scales->keys())
            ->where('date', '>=', $start)
            ->where('date', '<', $end)
            ->groupBy('devid', DB::raw("DATE_FORMAT(date, '%Y-%m')"));

        $rows = DB::table($table . ' as M')
            ->joinSub($lastPerMonth, 'LM', function ($join) {
                $join->on('LM.devid', '=', 'M.devid')->on('LM.max_date', '=', 'M.date');
            })
            ->orderBy('M.date')
            ->get(['M.devid', 'M.date', 'M.value']);

        $readings = [];
        foreach ($rows as $row) {
            $readings[(int) $row->devid][substr($row->date, 0, 7)] = [
                'reading' => $row->value / ($scales[(int) $row->devid] ?? 1),
                'date' => $row->date,
            ];
        }

        $periods = self::periods($from, $to);
        $result = [];

        foreach ($readings as $devid => $months) {
            foreach ($periods as $period) {
                if (! isset($months[$period])) {
                    continue;
                }
                $previous = $months[Carbon::createFromFormat('Y-m-d', $period . '-01')->subMonth()->format('Y-m')] ?? null;
                $reading = $months[$period]['reading'];
                $consumption = null;
                if ($previous !== null) {
                    $diff = $reading - $previous['reading'];
                    $consumption = $diff >= 0 ? $diff : $reading;
                }
                $result[$devid][$period] = $months[$period] + ['consumption' => $consumption];
            }
        }

        return $result;
    }

    /**
     * Ошибки прибора для его страницы: код ошибки из lastdata, нет данных > 3 дней,
     * и показания в истории, которые уменьшились (у водомера так быть не должно).
     *
     * @param  array  $history  — из history(), новые сверху
     * @return array<int, array{date: ?string, text: string}>
     */
    public static function problems(array $device, array $history): array
    {
        $problems = [];

        if ($device['error'] ?? null) {
            $problems[] = ['date' => $device['error_date'] ?? null, 'text' => 'Seadme veakood ' . $device['error']];
        }

        if (! $device['date']) {
            $problems[] = ['date' => null, 'text' => 'Seade pole andmeid saatnud'];
        } elseif (strtotime($device['date']) < now()->subDays(3)->getTimestamp()) {
            $problems[] = ['date' => $device['date'], 'text' => 'Andmed vanemad kui 3 päeva'];
        }

        // Jaoturid alustavad hooaja alguses nullist — langus pole viga
        if ($device['kind'] === self::KIND_WATER) {
            $chronological = array_reverse($history);
            for ($i = 1; $i < count($chronological); $i++) {
                $before = $chronological[$i - 1]['value'];
                $after = $chronological[$i]['value'];
                if ($after < $before) {
                    $problems[] = [
                        'date' => $chronological[$i]['date'],
                        'text' => sprintf('Näit vähenes: %s → %s', number_format($before, 3, '.', ' '), number_format($after, 3, '.', ' ')),
                    ];
                }
            }
        }

        usort($problems, fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']));

        return $problems;
    }

    public function device(int $objectId, int $devid): ?array
    {
        return collect($this->devices($objectId))->firstWhere('devid', $devid);
    }

    /**
     * История прибора (mlog_N), новые сверху. $from / $to — дни 'Y-m-d' включительно.
     */
    public function history(int $objectId, array $device, ?int $limit = 200, ?string $from = null, ?string $to = null): array
    {
        $corrected = DB::table('reading_corrections')
            ->where('object_id', $objectId)
            ->where('devid', $device['devid'])
            ->whereIn('action', ['history_add', 'history_edit'])
            ->get(['new_values'])
            ->map(fn ($row) => json_decode($row->new_values, true)['id'] ?? null)
            ->filter()
            ->flip();

        return DB::table('mlog_' . $objectId)
            ->where('devid', $device['devid'])
            ->when($from, fn ($query) => $query->where('date', '>=', $from . ' 00:00:00'))
            ->when($to, fn ($query) => $query->where('date', '<=', $to . ' 23:59:59'))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->when($limit, fn ($query) => $query->limit($limit))
            ->get(['id', 'date', 'value'])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'date' => $row->date,
                'value' => $row->value / $device['scale'],
                'corrected' => isset($corrected[(int) $row->id]),
            ])
            ->all();
    }

    public function corrections(int $objectId, int $devid, int $limit = 20)
    {
        return DB::table('reading_corrections')
            ->where('object_id', $objectId)
            ->where('devid', $devid)
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Добавить показание в историю вручную (например, прибор не передал данные).
     * Если оно новее текущего — обновляем и текущее значение прибора.
     */
    public function addHistory(int $objectId, array $device, string $date, float $value, string $user): void
    {
        DB::transaction(function () use ($objectId, $device, $date, $value, $user) {
            $raw = $this->toRaw($value, $device);
            $id = DB::table('mlog_' . $objectId)->insertGetId([
                'devid' => $device['devid'],
                'date' => $date,
                'value' => $raw,
            ]);

            $this->log($objectId, $device['devid'], 'history_add', null, ['id' => $id, 'date' => $date, 'value' => $raw], $user);
            $this->refreshCurrentFromHistory($objectId, $device, $user);
        });
    }

    public function updateHistory(int $objectId, array $device, int $rowId, string $date, float $value, string $user): void
    {
        DB::transaction(function () use ($objectId, $device, $rowId, $date, $value, $user) {
            $row = $this->historyRow($objectId, $device, $rowId);
            $raw = $this->toRaw($value, $device);
            $date = self::keepSeconds($row->date, $date);
            $current = $this->currentRow($objectId, $device);
            // До правки: после неё уже не узнать, из какой записи взяты месячные показания
            $monthValues = $this->monthValuesFrom($objectId, $device, $row, $current);

            DB::table('mlog_' . $objectId)->where('id', $rowId)->update(['date' => $date, 'value' => $raw]);

            $this->log($objectId, $device['devid'], 'history_edit',
                ['id' => $rowId, 'date' => $row->date, 'value' => $row->value],
                ['id' => $rowId, 'date' => $date, 'value' => $raw], $user);
            $this->refreshCurrentFromHistory($objectId, $device, $user, $current !== null && $current->date === $row->date);

            // Перенос записи в другой месяц месячные показания не меняет
            if ($monthValues !== [] && $raw !== (int) $row->value && substr($date, 0, 7) === substr($row->date, 0, 7)) {
                $this->updateMonthValues($objectId, $device, $current, array_fill_keys($monthValues, $raw), $user);
            }
        });
    }

    public function deleteHistory(int $objectId, array $device, int $rowId, string $user): void
    {
        DB::transaction(function () use ($objectId, $device, $rowId, $user) {
            $row = $this->historyRow($objectId, $device, $rowId);
            $current = $this->currentRow($objectId, $device);

            DB::table('mlog_' . $objectId)->where('id', $rowId)->delete();

            $this->log($objectId, $device['devid'], 'history_delete', ['id' => $rowId, 'date' => $row->date, 'value' => $row->value], null, $user);
            // Удалили запись, из которой взято текущее показание, — берём предыдущую
            $this->refreshCurrentFromHistory($objectId, $device, $user, $current !== null && $current->date === $row->date);
        });
    }

    /**
     * Правка текущих значений (lastdata_N), по которым считают потребление в отчётах:
     * дата и показание, месячное показание (mvalue) и предыдущее (prevVal).
     */
    public function updateCurrent(int $objectId, array $device, array $values, string $user): void
    {
        $table = 'lastdata_' . $objectId;

        DB::transaction(function () use ($table, $objectId, $device, $values, $user) {
            $old = DB::table($table)->where('devid', $device['devid'])->first();
            $new = [
                'date' => $old ? self::keepSeconds($old->date, $values['date']) : $values['date'],
                'value' => $this->toRaw($values['value'], $device),
                'mvalue' => $this->toRaw($values['mvalue'], $device),
                'prevVal' => $this->toRaw($values['prev_value'], $device),
            ];

            if ($old === null) {
                DB::table($table)->insert(['devid' => $device['devid']] + $new);
            } else {
                // Триггер ins_data_N при смене mvalue перезаписывает prevVal старым mvalue,
                // поэтому prevVal ставим отдельным запросом после mvalue
                DB::table($table)->where('devid', $device['devid'])->update(collect($new)->except('prevVal')->all());
                DB::table($table)->where('devid', $device['devid'])->update(['prevVal' => $new['prevVal']]);
            }

            $this->log($objectId, $device['devid'], 'current_edit',
                $old ? ['date' => $old->date, 'value' => $old->value, 'mvalue' => $old->mvalue, 'prevVal' => $old->prevVal] : null,
                $new, $user);
        });
    }

    /**
     * Замена сломанного прибора: в object_N у той же строки (квартира, тип) меняется номер.
     * История старого номера остаётся в mlog_N под старым devid. Если указан
     * начальный показатель нового прибора — он пишется в историю и в текущие значения.
     *
     * @return array новый прибор в виде device()
     */
    public function replaceDevice(int $objectId, array $device, int $newDevid, ?float $startValue, ?string $startDate, string $user): array
    {
        if ($newDevid === $device['devid']) {
            throw ValidationException::withMessages(['new_devid' => 'Uus number on sama mis praegune']);
        }
        if (DB::table('object_' . $objectId)->where('devid', $newDevid)->exists()) {
            throw ValidationException::withMessages(['new_devid' => 'Seade ' . $newDevid . ' on selles objektis juba olemas']);
        }

        DB::transaction(function () use ($objectId, $device, $newDevid, $startValue, $startDate, $user) {
            DB::table('object_' . $objectId)->where('devid', $device['devid'])->update(['devid' => $newDevid]);

            $change = ['location' => $device['location'], 'devtype' => $device['devtype']];
            $this->log($objectId, $device['devid'], 'devid_change', ['devid' => $device['devid']] + $change, ['devid' => $newDevid] + $change, $user);
            $this->log($objectId, $newDevid, 'devid_change', ['devid' => $device['devid']] + $change, ['devid' => $newDevid] + $change, $user);

            if ($startValue !== null) {
                $this->addHistory($objectId, ['devid' => $newDevid] + $device, $startDate ?? now()->format('Y-m-d H:i:s'), $startValue, $user);
            }
        });

        return $this->device($objectId, $newDevid);
    }

    /**
     * Зафиксировать показания месяца: снимок текущих значений всех приборов дома.
     * Повторная фиксация того же месяца перезаписывает снимок.
     */
    public function fixMonth(int $objectId, string $period, string $user): int
    {
        $devices = $this->devices($objectId);
        $now = now();

        DB::transaction(function () use ($objectId, $period, $user, $devices, $now) {
            DB::table('monthly_readings')->where('object_id', $objectId)->where('period', $period)->delete();

            foreach (array_chunk($devices, 500) as $chunk) {
                DB::table('monthly_readings')->insert(array_map(fn ($device) => $this->snapshotRow($device) + [
                    'object_id' => $objectId,
                    'period' => $period,
                    'fixed_by' => $user,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }
        });

        return count($devices);
    }

    /**
     * Записать, что сдали при чеке: показания всех приборов этого вида на сейчас
     */
    public function saveCheck(int $objectId, string $kind, string $user, ?string $sentTo): void
    {
        // Нет приборов этого вида (например, электричество: там другие колонки) — сохраняем только сам чек
        $devices = $this->kinds($objectId)[$kind] ? $this->devices($objectId, $kind) : [];

        DB::transaction(function () use ($objectId, $kind, $user, $sentTo, $devices) {
            $checkId = DB::table('object_checks')->insertGetId([
                'object_id' => $objectId,
                'step' => $kind,
                'user' => $user,
                'sent_to' => $sentTo,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach (array_chunk($devices, 500) as $chunk) {
                DB::table('object_check_readings')->insert(array_map(fn ($device) => $this->snapshotRow($device) + ['check_id' => $checkId], $chunk));
            }
        });
    }

    /**
     * Чеки объекта, новые сверху
     */
    public function checks(int $objectId, int $limit = 24)
    {
        return DB::table('object_checks as C')
            ->where('C.object_id', $objectId)
            ->select('C.*')
            ->selectSub(DB::table('object_check_readings as R')->whereColumn('R.check_id', 'C.id')->selectRaw('COUNT(*)'), 'devices')
            ->latest('C.id')
            ->limit($limit)
            ->get();
    }

    /**
     * Сданные показания в том же виде, что devices()
     */
    public function checkDevices(int $checkId): array
    {
        return $this->snapshotDevices(DB::table('object_check_readings')->where('check_id', $checkId)->get());
    }

    private function snapshotRow(array $device): array
    {
        return [
            'devid' => $device['devid'],
            'location' => $device['location'],
            'devtype' => $device['devtype'],
            'reading_date' => $device['date'],
            'value' => $this->toRaw($device['value'], $device),
            'mvalue' => $this->toRaw($device['mvalue'], $device),
            'prev_value' => $this->toRaw($device['prev_value'], $device),
        ];
    }

    /**
     * Зафиксированные месяцы: [['period' => '2026-09', 'count' => 120, 'fixed_at' => ..., 'fixed_by' => ...]]
     */
    public function fixedPeriods(int $objectId): array
    {
        return DB::table('monthly_readings')
            ->where('object_id', $objectId)
            ->groupBy('period')
            ->orderByDesc('period')
            ->get(['period', DB::raw('COUNT(*) as count'), DB::raw('MAX(created_at) as fixed_at'), DB::raw('MAX(fixed_by) as fixed_by')])
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * Снимок месяца в том же виде, что devices()
     */
    public function fixedDevices(int $objectId, string $period, ?string $kind = null, string $location = ''): array
    {
        return $this->snapshotDevices(DB::table('monthly_readings')
            ->where('object_id', $objectId)
            ->where('period', $period)
            ->when($location !== '', fn ($query) => $query->where('location', $location))
            ->get(), $kind);
    }

    private function snapshotDevices(Collection $rows, ?string $kind = null): array
    {
        return $rows
            ->map(function ($row) {
                $devtype = (int) $row->devtype;
                $scale = $this->legacy->deviceScale($devtype);

                return [
                    'devid' => (int) $row->devid,
                    'location' => (string) $row->location,
                    'devtype' => $devtype,
                    'kind' => self::kindOf($devtype),
                    'type_label' => self::typeLabel($devtype),
                    'scale' => $scale,
                    'date' => $row->reading_date,
                    'value' => $row->value !== null ? $row->value / $scale : null,
                    'mvalue' => $row->mvalue !== null ? $row->mvalue / $scale : null,
                    'prev_value' => $row->prev_value !== null ? $row->prev_value / $scale : null,
                ];
            })
            ->filter(fn ($device) => $kind === null || $device['kind'] === $kind)
            ->sortBy(fn ($device) => sprintf('%08d%s|%010d', (int) $device['location'], $device['location'], $device['devid']))
            ->values()
            ->all();
    }

    private function historyRow(int $objectId, array $device, int $rowId): object
    {
        $row = DB::table('mlog_' . $objectId)->where('id', $rowId)->where('devid', $device['devid'])->first();

        if ($row === null) {
            throw ValidationException::withMessages(['reading' => 'Näitu ei leitud']);
        }

        return $row;
    }

    private function currentRow(int $objectId, array $device): ?object
    {
        return DB::table('lastdata_' . $objectId)->where('devid', $device['devid'])->first();
    }

    /**
     * Форма отдаёт время без секунд. Если минуту не меняли — оставляем исходное время:
     * иначе запись становится старше текущего показания, и правка до него не доходит.
     */
    private static function keepSeconds(string $original, string $submitted): string
    {
        return substr($original, 0, 16) === substr($submitted, 0, 16) ? $original : $submitted;
    }

    /**
     * Какие месячные показания (mvalue / prevVal) взяты из этой записи истории.
     * По ним считают таблица объекта и отчёт по воде, поэтому правка записи должна дойти и до них.
     * mvalue — последняя запись прошлого месяца (или текущего, если месяц уже закрыт),
     * prevVal — последняя запись месяца перед ним. Не совпало значение — запись ни при чём.
     *
     * @return string[]
     */
    private function monthValuesFrom(int $objectId, array $device, object $row, ?object $current): array
    {
        if ($current === null) {
            return [];
        }

        $lastOf = function (Carbon $month) use ($objectId, $device): ?object {
            return DB::table('mlog_' . $objectId)
                ->where('devid', $device['devid'])
                ->where('date', '>=', $month->format('Y-m-d H:i:s'))
                ->where('date', '<', $month->copy()->addMonth()->format('Y-m-d H:i:s'))
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->first();
        };
        $matches = fn (?object $entry, $value): bool => $entry !== null && $value !== null && (int) $entry->value === (int) $value;

        $thisMonth = Carbon::parse($current->date)->startOfMonth();
        foreach ([$thisMonth->copy()->subMonth(), $thisMonth] as $month) {
            $end = $lastOf($month);
            if (! $matches($end, $current->mvalue)) {
                continue;
            }
            if ((int) $end->id === (int) $row->id) {
                return ['mvalue'];
            }
            $start = $lastOf($month->copy()->subMonth());

            return $matches($start, $current->prevVal) && (int) $start->id === (int) $row->id ? ['prevVal'] : [];
        }

        return [];
    }

    private function updateMonthValues(int $objectId, array $device, object $current, array $changes, string $user): void
    {
        $old = ['mvalue' => $current->mvalue, 'prevVal' => $current->prevVal];
        $new = array_merge($old, $changes);

        // Отдельными запросами: триггер ins_data_N при смене mvalue перезаписывает prevVal
        foreach ($new as $column => $value) {
            DB::table('lastdata_' . $objectId)->where('devid', $device['devid'])->update([$column => $value]);
        }

        $this->log($objectId, $device['devid'], 'current_edit', $old, $new, $user);
    }

    /**
     * Текущее значение прибора = самая новая запись истории (как при импорте).
     * $force — текущее значение было взято из изменённой / удалённой записи: берём новую последнюю,
     * даже если она старше.
     */
    private function refreshCurrentFromHistory(int $objectId, array $device, string $user, bool $force = false): void
    {
        $latest = DB::table('mlog_' . $objectId)->where('devid', $device['devid'])->orderByDesc('date')->orderByDesc('id')->first();
        $current = $this->currentRow($objectId, $device);

        if ($latest === null || (! $force && $current !== null && strtotime($current->date) > strtotime($latest->date))) {
            return;
        }

        if ($current !== null && $current->date === $latest->date && (int) $current->value === (int) $latest->value) {
            return;
        }

        DB::table('lastdata_' . $objectId)->updateOrInsert(
            ['devid' => $device['devid']],
            ['date' => $latest->date, 'value' => $latest->value, 'inserterd' => now()]
        );

        $this->log($objectId, $device['devid'], 'current_edit',
            $current ? ['date' => $current->date, 'value' => $current->value] : null,
            ['date' => $latest->date, 'value' => $latest->value], $user);
    }

    private function toRaw(?float $value, array $device): ?int
    {
        return $value === null ? null : (int) round($value * $device['scale']);
    }

    private function log(int $objectId, int $devid, string $action, ?array $old, ?array $new, string $user): void
    {
        DB::table('reading_corrections')->insert([
            'object_id' => $objectId,
            'devid' => $devid,
            'action' => $action,
            'old_values' => $old !== null ? json_encode($old) : null,
            'new_values' => $new !== null ? json_encode($new) : null,
            'user' => $user,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
