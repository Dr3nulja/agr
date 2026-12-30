<?php

namespace Tests\Feature;

use App\Models\AgrObject;
use App\Models\User;
use App\Services\Legacy\LegacyObjectsService;
use App\Services\ObjectListStats;
use App\Services\ReadingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLegacyObjectTables;
use Tests\TestCase;

class ObjectsPageTest extends TestCase
{
    use RefreshDatabase;
    use CreatesLegacyObjectTables;

    private array $legacyObjects = [];

    protected function tearDown(): void
    {
        foreach ($this->legacyObjects as $objectId) {
            $this->dropLegacyObjectTables($objectId);
        }

        parent::tearDown();
    }

    private function user(int $role = 1): array
    {
        $user = User::create(['name' => 'Õnne', 'login' => 'user' . $role, 'pass' => 'secret', 'role' => $role]);

        return ['user_id' => $user->id, 'user' => $user];
    }

    /**
     * $devices — [devid => devtype]; lastSession — минут назад по часам базы, null — связи не было
     */
    private function object(string $address, array $devices = [], array $attributes = [], ?int $sessionAge = 5): AgrObject
    {
        $object = AgrObject::create($attributes + [
            'address' => $address, 'City' => 'Tallinn', 'IMEI' => (string) mt_rand(100000000, 999999999),
            'dtype' => 1, 'status' => 1, 'Company' => 1, 'manager' => 1,
        ]);
        DB::table('objects')->where('id', $object->id)->update([
            'lastSession' => $sessionAge === null ? null : DB::raw('DATE_SUB(NOW(), INTERVAL ' . $sessionAge . ' MINUTE)'),
        ]);
        $this->createLegacyObjectTables($object->id);
        $this->legacyObjects[] = $object->id;
        foreach ($devices as $devid => $devtype) {
            DB::table('object_' . $object->id)->insert(['devid' => $devid, 'location' => '1', 'devtype' => $devtype]);
            DB::table('lastdata_' . $object->id)->insert(['devid' => $devid, 'date' => DB::raw('NOW()'), 'value' => 1000]);
        }

        return $object;
    }

    public function test_tabs_filter_the_list_and_show_counts(): void
    {
        $session = $this->user();
        $this->object('Korras 1', [1 => 1]);
        $this->object('Vaikne 2', [1 => 1], [], 2 * 1440);
        $this->object('Kadunud 3', [1 => 1], [], null);
        $broken = $this->object('Vigane 4', [1 => 1, 2 => 32]);
        DB::table('lastdata_' . $broken->id)->where('devid', 1)->update(['error' => 4]);
        DB::table('lastdata_' . $broken->id)->where('devid', 2)->update(['date' => '2020-01-01']);
        $this->object('Suletud 5', [1 => 1], ['status' => 2], 9 * 1440);
        $this->object('Esitatud 6', [1 => 1], ['selDate' => now()]);

        $all = ['Korras 1', 'Vaikne 2', 'Kadunud 3', 'Vigane 4', 'Suletud 5', 'Esitatud 6'];
        $tabs = [
            '' => $all,
            '?tab=active' => ['Korras 1', 'Vaikne 2', 'Kadunud 3', 'Vigane 4', 'Esitatud 6'],
            '?tab=offline' => ['Vaikne 2', 'Kadunud 3'],
            '?tab=errors' => ['Vigane 4'],
            '?tab=unsubmitted' => ['Korras 1', 'Vaikne 2', 'Kadunud 3', 'Vigane 4', 'Suletud 5'],
            '?tab=inactive' => ['Suletud 5'],
            '?tab=submitted' => ['Esitatud 6'],
            '?status=2' => ['Suletud 5'],
            '?tab=jama' => $all,
        ];
        foreach ($tabs as $query => $expected) {
            $page = $this->withSession($session)->get('/objects' . $query)->assertOk()->assertSee(count($expected) . ' objekti');
            foreach ($all as $address) {
                in_array($address, $expected, true)
                    ? $page->assertSee('<strong>' . $address . '</strong>', false)
                    : $page->assertDontSee('<strong>' . $address . '</strong>', false);
            }
        }

        $this->withSession($session)->get('/objects')
            ->assertSeeInOrder(['Kõik <b class="">6', 'Aktiivsed <b class="">5', 'Ühenduseta <b class="is-warn">2', 'Vigadega <b class="is-bad">1', 'Esitamata <b class="">5', 'Mitteaktiivsed <b class="">1'], false)
            ->assertSee('1 / 6')
            ->assertSee('5 min tagasi')->assertSee('2 päeva tagasi')->assertSee('pole olnud')
            ->assertSee('1 viga')->assertSee('1 soojus');
    }

    public function test_search_finds_by_id_and_tabs_keep_filters(): void
    {
        $session = $this->user();
        $first = $this->object('Esimene', [], ['dtype' => 2]);
        $this->object('Teine');

        $this->withSession($session)->get('/objects?search=' . $first->id)->assertSee('Esimene')->assertDontSee('Teine');
        $this->withSession($session)->get('/objects?search=tallinn&dtype=2&tab=active')
            ->assertSee('Esimene')->assertDontSee('Teine')
            ->assertSee('search=tallinn&amp;dtype=2&amp;tab=errors', false)
            ->assertSee('Lähtesta filtrid');
    }

    public function test_selected_objects_are_checked_together(): void
    {
        $session = $this->user();
        $water = $this->object('Vesi', [1 => 1]);
        $both = $this->object('Mõlemad', [1 => 1, 2 => 32]);
        $done = $this->object('Tehtud', [1 => 1], ['selDate' => now()]);
        $other = $this->object('Valimata', [1 => 1]);

        $this->withSession($session)->from('/objects?tab=active')
            ->post('/objects/bulk-check', ['ids' => [$water->id, $both->id, $done->id]])
            ->assertRedirect('/objects?tab=active')
            ->assertSessionHas('success', 'Objektid — kõik esitatud: 1, vesi esitatud, soojus veel ootab: 1, oli juba esitatud: 1');

        $this->assertSame(AgrObject::CHECK_ALL, $water->fresh()->checkState());
        $this->assertSame(AgrObject::CHECK_WATER, $both->fresh()->checkState());
        $this->assertSame(AgrObject::CHECK_NONE, $other->fresh()->checkState());
        // Сданные показания сохранились и при массовом чеке
        $this->assertSame(2, DB::table('object_checks')->count());
        $this->assertSame(2, DB::table('object_check_readings')->count());

        $this->withSession($session)->post('/objects/bulk-check', [])->assertSessionHasErrors('ids');
    }

    public function test_selected_objects_export_to_excel(): void
    {
        $session = $this->user();
        $first = $this->object('Aia 1', [1 => 1, 2 => 32], ['Description' => '=1+1']);
        $this->object('Mitte see 2');

        $response = $this->withSession($session)->post('/objects/bulk-export', ['ids' => [$first->id]])->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        unlink($path);

        $this->assertSame(2, $sheet->getHighestRow());
        $this->assertSame(['Aia 1', '=1+1', 'vesi + soojus', 'Esitamata'], array_map(fn ($cell) => $sheet->getCell($cell)->getValue(), ['B2', 'D2', 'I2', 'L2']));
        $this->assertEquals(2, $sheet->getCell('J2')->getValue());
    }

    public function test_ordinary_user_sees_list_without_admin_actions(): void
    {
        $session = $this->user(2);
        $object = $this->object('Aia 1', [1 => 1]);

        $this->withSession($session)->get('/objects')->assertOk()->assertSee('Aia 1')
            ->assertDontSee('class="ob-check"', false)->assertDontSee('id="bulkBar"', false)->assertDontSee('Lisa objekt')
            ->assertSee('Logi välja');
        $this->withSession($session)->post('/objects/bulk-check', ['ids' => [$object->id]])->assertRedirect('/objects');
        $this->withSession($session)->post('/objects/bulk-export', ['ids' => [$object->id]])->assertRedirect('/objects');
        $this->assertNull($object->fresh()->selDate);
    }

    public function test_list_numbers_match_object_page_and_odd_tables_do_not_break_it(): void
    {
        $normal = $this->object('Tavaline', [1 => 1, 2 => 2, 3 => 32, 4 => 6]);
        DB::table('lastdata_' . $normal->id)->where('devid', 1)->update(['date' => '2020-01-01', 'error' => 1]);
        DB::table('lastdata_' . $normal->id)->where('devid', 3)->delete();
        $odd = $this->object('Imelik', [1 => 1]);
        DB::statement('ALTER TABLE lastdata_' . $odd->id . ' DROP COLUMN error');
        $empty = $this->object('Tühi');
        $missing = AgrObject::create(['address' => 'Tabeliteta', 'City' => 'Tallinn', 'IMEI' => '1', 'dtype' => 1, 'status' => 1, 'Devqtty' => 7]);

        $stats = app(ObjectListStats::class)->for([$normal->id, $odd->id, $empty->id, $missing->id]);
        $this->assertSame(
            app(LegacyObjectsService::class)->getObjectErrorCounts($normal->id),
            array_intersect_key($stats[$normal->id], array_flip(['errors', 'water_errors', 'heat_errors']))
        );
        $this->assertSame(app(ReadingsService::class)->kinds($normal->id), ['water' => $stats[$normal->id]['water'], 'heat' => $stats[$normal->id]['heat']]);
        $this->assertSame([4, 0, null], [$stats[$normal->id]['devices'], $stats[$empty->id]['devices'], $stats[$missing->id]['devices']]);

        $this->withSession($this->user())->get('/objects')->assertOk()->assertSee('Imelik')->assertSee('Tabeliteta');
    }
}
