<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Цифры для списка объектов: приборы, вода / тепло, ошибки. Таблицы приборов у каждого
 * дома свои (object_N, lastdata_N), поэтому дома считаются пачками через UNION ALL,
 * а не по несколько запросов на каждый.
 */
class ObjectListStats
{
    private const CHUNK = 50;
    private const CACHE_SECONDS = 300;

    private const EMPTY = [
        'devices' => null, 'water' => false, 'heat' => false,
        'errors' => 0, 'water_errors' => 0, 'heat_errors' => 0,
    ];

    /**
     * [id объекта => devices (null — таблиц приборов нет), water, heat, errors, water_errors, heat_errors]
     */
    public function for(array $objectIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $objectIds)));
        $stats = array_fill_keys($ids, self::EMPTY);
        if ($ids === []) {
            return [];
        }

        $names = [];
        foreach ($ids as $id) {
            array_push($names, 'object_' . $id, 'lastdata_' . $id);
        }
        $tables = [];
        foreach (array_chunk($names, 500) as $chunk) {
            $tables += DB::table('information_schema.tables')
                ->whereRaw('table_schema = DATABASE()')
                ->whereIn('table_name', $chunk)
                ->selectRaw('table_name AS name')
                ->pluck('name')->flip()->all();
        }

        $queries = [];
        foreach ($ids as $id) {
            if (isset($tables['object_' . $id])) {
                $queries[] = $this->query($id, isset($tables['lastdata_' . $id]));
            }
        }

        foreach (array_chunk($queries, self::CHUNK) as $chunk) {
            foreach ($this->run($chunk) as $row) {
                $stats[(int) $row->oid] = [
                    'devices' => (int) $row->devices,
                    'water' => (int) $row->water > 0,
                    'heat' => (int) $row->heat > 0,
                    'errors' => (int) $row->errors,
                    'water_errors' => (int) $row->water_errors,
                    'heat_errors' => (int) $row->heat_errors,
                ];
            }
        }

        return $stats;
    }

    /**
     * Активные дома, где есть ошибки. Считается по всем домам, поэтому на 5 минут в кэше.
     */
    public function objectsWithErrors(): array
    {
        return Cache::remember('objects-with-errors', self::CACHE_SECONDS, function () {
            $ids = DB::table('objects')->where('status', 1)->pluck('id')->all();

            return array_keys(array_filter(
                $this->for($ids),
                fn ($row) => $row['errors'] + $row['water_errors'] + $row['heat_errors'] > 0
            ));
        });
    }

    /**
     * Те же правила, что LegacyObjectsService::getObjectErrorCounts() и ReadingsService::kinds()
     */
    private function query(int $id, bool $hasLastdata): string
    {
        $stale = '(L.date < DATE_SUB(NOW(), INTERVAL 3 DAY) OR L.inserterd IS NULL)';
        $errors = $hasLastdata
            ? "SUM(L.error IS NOT NULL) AS errors,
               SUM($stale AND O.devtype IN (1, 2)) AS water_errors,
               SUM($stale AND (O.devtype = 3 OR O.devtype BETWEEN 30 AND 39)) AS heat_errors"
            : '0 AS errors, 0 AS water_errors, 0 AS heat_errors';
        $join = $hasLastdata ? "LEFT JOIN lastdata_$id L ON O.devid = L.devid" : '';

        return "SELECT $id AS oid, COUNT(*) AS devices,
               SUM(O.devtype IN (1, 2) OR O.devtype BETWEEN 10 AND 29) AS water,
               SUM(O.devtype = 3 OR O.devtype BETWEEN 30 AND 39) AS heat,
               $errors
            FROM object_$id O $join";
    }

    private function run(array $queries): array
    {
        try {
            return DB::select(implode(' UNION ALL ', $queries));
        } catch (QueryException $e) {
            // Таблица одного дома устроена иначе — остальные из пачки всё равно посчитать
            if (count($queries) === 1) {
                report($e);

                return [];
            }

            return array_merge(...array_map(fn ($query) => $this->run([$query]), $queries));
        }
    }
}
