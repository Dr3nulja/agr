<?php

namespace Tests\Feature;

use App\Models\AgrObject;
use App\Services\Legacy\LegacyObjectsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLegacyObjectTables;
use Tests\TestCase;

class SoeCostCalculationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesLegacyObjectTables;

    /**
     * A single apartment with a single Apator heat allocator, 50/50 m2-vs-sensor
     * split: the whole payment must land on that one apartment, split evenly.
     */
    public function test_single_apartment_single_radiator_splits_evenly(): void
    {
        $object = AgrObject::create([
            'address' => 'Test Street 3',
            'City' => 'Tallinn',
            'IMEI' => '333333333333333',
            'dtype' => 1, // Apator
            'status' => 1,
            'm2_andur' => 50, // 50% by area, 50% by sensor reading
        ]);

        $this->createLegacyObjectTables($object->id);

        DB::table('flat_' . $object->id)->insert([
            'location' => 'Apt1',
            'size' => 100,
        ]);

        DB::table('object_' . $object->id)->insert([
            'devid' => 7001,
            'location' => 'Apt1',
            'devtype' => 3,
        ]);

        DB::table('heat_' . $object->id)->insert([
            'devid' => 7001,
            'power' => 1000,
            'cof' => 1.0,
            'size' => '10',
            'description' => '',
        ]);

        // Apator devices are read as an absolute lifetime value; a reading
        // dated in a past month makes the calculator use `value` (not `mvalue`).
        DB::table('lastdata_' . $object->id)->insert([
            'devid' => 7001,
            'date' => '2026-07-01 00:00:00',
            'value' => 300,
            'mvalue' => 999, // must be ignored for month=8 with a July reading
            'prevVal' => 0,
        ]);

        $report = app(LegacyObjectsService::class)->calculateSoeCosts($object->id, 8, 100.0);

        $this->assertCount(1, $report['flats']);
        $flat = $report['flats'][0];

        $this->assertEqualsWithDelta(50.0, $flat['m2_value'], 0.01);
        $this->assertEqualsWithDelta(50.0, $flat['sensor_value'], 0.01);
        $this->assertEqualsWithDelta(100.0, $flat['total'], 0.01);
        $this->assertEqualsWithDelta(100.0, $report['grand']['total'], 0.01);

        $this->dropLegacyObjectTables($object->id);
    }

    /**
     * Lisatasu как в старой системе: за каждый распределитель, сверху, только на листе квартиры
     */
    public function test_fee_per_allocator_is_added_on_the_apartment_sheet(): void
    {
        $object = AgrObject::create([
            'address' => 'Test Street 5', 'City' => 'Tallinn', 'IMEI' => '555555555555555',
            'dtype' => 2, 'status' => 1, 'm2_andur' => 50, 'kuluM2' => 1,
        ]);
        $id = $object->id;
        $this->createLegacyObjectTables($id);
        DB::table('flat_' . $id)->insert([['location' => '1/2', 'size' => 50], ['location' => '2', 'size' => 50]]);
        foreach ([7001 => ['1/2', 30], 7002 => ['1/2', 10], 7003 => ['2', 60]] as $devid => [$location, $diff]) {
            DB::table('object_' . $id)->insert(['devid' => $devid, 'location' => $location, 'devtype' => 32]);
            DB::table('heat_' . $id)->insert(['devid' => $devid, 'power' => 1000, 'cof' => 1, 'size' => '10', 'description' => '']);
            DB::table('lastdata_' . $id)->insert(['devid' => $devid, 'date' => '2026-10-01 00:00:00', 'value' => 0, 'mvalue' => 100 + $diff, 'prevVal' => 100]);
        }
        $user = \App\Models\User::create(['name' => 'Admin', 'login' => 'admin', 'pass' => 'secret', 'role' => 1]);
        $session = ['user_id' => $user->id, 'user' => $user];
        $save = fn (array $form) => $this->withSession($session)
            ->post("/objects/$id/soe/save", $form + ['kuludm2' => 1, 'm2_source' => 50, 'lisamaks' => '0.35'])->assertSessionHasNoErrors();
        $load = function () use ($session, $id) {
            $response = $this->withSession($session)->get("/objects/$id/soe/report.xlsx?maks=100&kuu=9")->assertOk();
            $file = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';
            file_put_contents($file, $response->streamedContent());
            $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);
            @unlink($file);

            return $book;
        };

        $save(['lisamaksen' => 'on', 'eraldileht' => 'on']);
        $book = $load();
        $this->assertSame(['SOE Report', 'Korter 1-2', 'Korter 2'], $book->getSheetNames());
        // Общая таблица — только распределение платежа, без доплаты
        $this->assertEqualsWithDelta(45.0, $book->getSheet(0)->getCell('E6')->getValue(), 0.001);
        $this->assertEqualsWithDelta(100.0, $book->getSheet(0)->getCell('E8')->getValue(), 0.001);
        $sheet = $book->getSheet(1);
        $this->assertEquals([2, 0.35], [$sheet->getCell('D16')->getValue(), $sheet->getCell('E16')->getValue()]);
        $this->assertEqualsWithDelta(0.70, $sheet->getCell('F16')->getValue(), 0.001);
        $this->assertEqualsWithDelta(45.70, $sheet->getCell('F18')->getValue(), 0.001);
        $this->assertEqualsWithDelta(0.914, $sheet->getCell('G18')->getValue(), 0.001);
        $this->assertEqualsWithDelta(55.35, $book->getSheet(2)->getCell('F18')->getValue(), 0.001);

        $save(['eraldileht' => 'on']);
        $sheet = $load()->getSheet(1);
        $this->assertNull($sheet->getCell('F16')->getValue());
        $this->assertEqualsWithDelta(45.0, $sheet->getCell('F18')->getValue(), 0.001);

        $save(['lisamaksen' => 'on']);
        $this->assertSame(1, $load()->getSheetCount());

        $this->dropLegacyObjectTables($id);
    }

    /**
     * Two apartments of unequal size, no sensors at all: cost must split
     * purely by area (m2), nothing lost or double-counted.
     */
    public function test_cost_splits_by_area_when_no_radiators_present(): void
    {
        $object = AgrObject::create([
            'address' => 'Test Street 4',
            'City' => 'Tallinn',
            'IMEI' => '444444444444444',
            'dtype' => 1,
            'status' => 1,
            'm2_andur' => 100, // 100% by area
        ]);

        $this->createLegacyObjectTables($object->id);

        DB::table('flat_' . $object->id)->insert([
            ['location' => 'Apt1', 'size' => 30],
            ['location' => 'Apt2', 'size' => 70],
        ]);

        $report = app(LegacyObjectsService::class)->calculateSoeCosts($object->id, 8, 100.0);

        $byLocation = collect($report['flats'])->keyBy('location');

        $this->assertEqualsWithDelta(30.0, $byLocation['Apt1']['total'], 0.01);
        $this->assertEqualsWithDelta(70.0, $byLocation['Apt2']['total'], 0.01);

        $this->dropLegacyObjectTables($object->id);
    }
}
