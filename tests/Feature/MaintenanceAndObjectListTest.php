<?php

namespace Tests\Feature;

use App\Models\AgrObject;
use App\Models\MaintenanceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaintenanceAndObjectListTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): array
    {
        $user = User::create(['name' => 'Admin', 'login' => 'admin', 'pass' => 'secret', 'role' => 1]);

        return ['user_id' => $user->id, 'user' => $user];
    }

    public function test_app_sends_maintenance_and_resend_does_not_duplicate(): void
    {
        $payload = [
            'kind' => 'heat',
            'address' => '  Narva mnt 5, Tallinn ',
            'comment' => 'Radiaator lekib',
            'installer' => 'Jaan Tamm',
            'client_uuid' => 'c0ffee00-0000-4000-8000-0000000000aa',
        ];

        $first = $this->post('/insert_hooldus', $payload)->assertOk()->json();
        $this->assertSame('ok', $first['status']);
        $retry = $this->post('/insert_hooldus', $payload)->assertOk()->json();
        $this->assertSame($first['id'], $retry['id']);

        $this->assertSame(1, MaintenanceRequest::count());
        $item = MaintenanceRequest::first();
        $this->assertSame('Narva mnt 5, Tallinn', $item->address);
        $this->assertSame('Soojus', $item->kindLabel());
    }

    public function test_maintenance_report_pdf_and_excel_follow_filters(): void
    {
        Storage::fake();
        ob_start();
        imagejpeg(imagecreatetruecolor(60, 40));
        $jpeg = base64_encode(ob_get_clean());
        $send = fn (array $data) => $this->post('/insert_hooldus', $data + ['kind' => 'seals', 'address' => 'Narva mnt 5'])->assertOk()->json('id');
        $first = $send(['apartment' => '10', 'comment' => '=1+1 plomm maha kistud', 'photo_after' => $jpeg, 'signature' => $jpeg]);
        $send(['apartment' => '2', 'address' => 'narva  mnt 5', 'comment' => 'Uus plomm']);
        $send(['apartment' => '1', 'address' => 'Tartu mnt 1', 'kind' => 'water', 'comment' => 'Kraan lekkis']);
        $send(['apartment' => '3', 'comment' => 'Vana kirje']);
        MaintenanceRequest::where('apartment', '3')->update(['created_at' => '2026-01-10 10:00:00']);
        $session = $this->admin();
        $query = '?state=all&address=mnt&from=' . today()->format('Y-m-d');

        $this->get('/hooldus/print')->assertRedirect('/login');
        $this->withSession($session)->get('/hooldus' . $query)->assertOk()
            ->assertSee('/hooldus/print?', false)->assertSee('/hooldus/export.xlsx?', false)->assertDontSee('Vana kirje');

        // Дом один, хоть адрес и вписан по-разному; квартиры по порядку: 2, потом 10
        $this->withSession($session)->get('/hooldus/print' . $query)->assertOk()
            ->assertSeeInOrder(['Korter 2', 'Uus plomm', 'Korter 10', 'plomm maha kistud', 'Tartu mnt 1', 'Kraan lekkis'])
            ->assertSee('/hooldus/' . $first . '/signature', false)->assertDontSee('Vana kirje');
        $this->withSession($session)->get('/hooldus/print?id=' . $first)->assertOk()->assertSee('Korter 10')->assertDontSee('Uus plomm');
        $this->withSession($session)->get('/hooldus/print?id=999999')->assertNotFound();

        $response = $this->withSession($session)->get('/hooldus/export.xlsx?photos=1&kind=seals&address=Narva')->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';
        file_put_contents($file, $response->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
        @unlink($file);
        $this->assertSame(['2', '3', '10'], [$sheet->getCell('D5')->getValue(), $sheet->getCell('D6')->getValue(), $sheet->getCell('D7')->getValue()]);
        $this->assertSame('=1+1 plomm maha kistud', $sheet->getCell('G7')->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $sheet->getCell('G7')->getDataType());
        $this->assertCount(2, $sheet->getDrawingCollection());
    }

    public function test_app_sends_full_maintenance_form_with_photos(): void
    {
        Storage::fake();
        $jpeg = base64_encode("\xFF\xD8\xFF\xE0" . str_repeat('x', 32));

        $response = $this->post('/insert_hooldus', [
            'kind' => 'heat',
            'address' => 'Narva mnt 5, Tallinn',
            'installer' => 'Jaan Tamm',
            'client_uuid' => 'c0ffee00-0000-4000-8000-0000000000bb',
            'house_id' => '-1',
            'device_type' => 'allocator',
            'action_type' => 'replace',
            'apartment' => '12',
            'qr_id' => '61234567',
            'radiator_type' => 'Paneel',
            'radiator_width' => '600',
            'dn_type' => '',
            'apartment_comment' => 'Uks oli lukus',
            'photo_after' => $jpeg,
            'signature' => $jpeg,
        ])->assertOk();
        $this->assertSame('ok', $response->json('status'));

        $item = MaintenanceRequest::first();
        $this->assertSame('replace', $item->action_type);
        $this->assertSame('12', $item->apartment);
        $this->assertSame('61234567', $item->qr_id);
        $this->assertSame('Paneel', $item->data['radiator_type']);
        // Служебные поля и картинки не дублируются в data
        foreach (['house_id', 'device_type', 'kind', 'address', 'installer', 'client_uuid', 'photo_after', 'signature'] as $key) {
            $this->assertArrayNotHasKey($key, $item->data);
        }
        $this->assertNull($item->photo_before);
        Storage::assertExists($item->photo_after);
        Storage::assertExists($item->signature);

        $fields = $item->fields();
        $this->assertSame(['Radiaatori tüüp', 'Paneel'], $fields['radiator_type']);
        // Тепло = распределитель: поля водомера не показываются
        $this->assertArrayNotHasKey('dn_type', $fields);

        $this->get('/hooldus/' . $item->id . '/signature')->assertRedirect('/login');
        $session = $this->admin();
        $this->withSession($session)->get('/hooldus/' . $item->id . '/signature')->assertOk();
        $this->withSession($session)->get('/hooldus/' . $item->id . '/photo_before')->assertNotFound();

        $this->withSession($session)->get('/hooldus')->assertOk()
            ->assertSee('Vahetus · Krt 12 · QR: 61234567')
            ->assertSee('Vaata andmeid ja pilte')
            ->assertSee('Uks oli lukus');

        $this->withSession($session)->delete('/hooldus/' . $item->id)->assertRedirect();
        Storage::assertMissing($item->signature);
    }

    public function test_app_sends_short_maintenance_form_for_seals(): void
    {
        Storage::fake();
        $jpeg = base64_encode("\xFF\xD8\xFF\xE0" . str_repeat('x', 32));

        $response = $this->post('/insert_hooldus', [
            'kind' => 'seals',
            'address' => 'Narva mnt 5, Tallinn',
            'installer' => 'Jaan Tamm',
            'client_uuid' => 'c0ffee00-0000-4000-8000-0000000000cc',
            'apartment' => '7',
            'comment' => 'Plomm oli maha kistud, panin uue',
            'photo_before' => '',
            'photo_after' => $jpeg,
            'signature' => $jpeg,
        ])->assertOk();
        $this->assertSame('ok', $response->json('status'));

        $item = MaintenanceRequest::first();
        $this->assertSame('Plommid', $item->kindLabel());
        $this->assertSame('🔒', $item->kindIcon());
        $this->assertSame('7', $item->apartment);
        $this->assertSame('Plomm oli maha kistud, panin uue', $item->comment);
        $this->assertNull($item->photo_before);
        Storage::assertExists($item->photo_after);
        Storage::assertExists($item->signature);
        // Без вида прибора нет полей формы установки
        $this->assertSame([], $item->fields());

        $this->post('/insert_hooldus', [
            'kind' => 'thermostat',
            'address' => 'Narva mnt 5, Tallinn',
            'apartment' => '8',
            'comment' => 'Termostaat ei reguleerinud',
            'client_uuid' => 'c0ffee00-0000-4000-8000-0000000000dd',
        ])->assertOk();

        $session = $this->admin();
        $this->withSession($session)->get('/hooldus')->assertOk()
            ->assertSee('🔒 Plommid')
            ->assertSee('🌡️ Termostaat')
            ->assertSee('Kõik liigid')
            ->assertSee('Plomm oli maha kistud, panin uue')
            ->assertSee('Krt 7')
            ->assertDontSee('Foto pärast');
        $this->withSession($session)->get('/hooldus?kind=thermostat')->assertOk()
            ->assertSee('Termostaat ei reguleerinud')
            ->assertDontSee('Plomm oli maha kistud');
    }

    public function test_maintenance_requires_kind_and_address(): void
    {
        $this->post('/insert_hooldus', ['kind' => 'gas', 'address' => ''])
            ->assertStatus(422)
            ->assertJsonPath('errors.kind.0', 'Vali, mida hooldad')
            ->assertJsonPath('errors.address.0', 'Sisesta aadress');
    }

    public function test_dashboard_lists_and_closes_maintenance(): void
    {
        $this->get('/hooldus')->assertRedirect('/login');

        $session = $this->admin();
        $item = MaintenanceRequest::create(['kind' => 'water', 'address' => 'Pärnu mnt 1']);

        $this->withSession($session)->get('/hooldus')->assertOk()->assertSee('Pärnu mnt 1');

        $this->withSession($session)->post('/hooldus/' . $item->id . '/done')->assertRedirect();
        $this->assertNotNull($item->fresh()->done_at);

        // Tehtud kirje kaob avatud nimekirjast
        $this->withSession($session)->get('/hooldus')->assertOk()->assertDontSee('Pärnu mnt 1');
        $this->withSession($session)->get('/hooldus?state=done')->assertOk()->assertSee('Pärnu mnt 1');
    }

    public function test_maintenance_shows_apartment_signature_from_same_address(): void
    {
        $session = $this->admin();
        $signed = MaintenanceRequest::create(['kind' => 'heat', 'address' => 'Pärnu mnt 1', 'apartment' => '5', 'signature' => 'maintenance/1/signature.jpg']);
        $unsigned = MaintenanceRequest::create(['kind' => 'water', 'address' => 'pärnu mnt 1', 'apartment' => '5', 'qr_id' => 'W1']);
        $otherAddress = MaintenanceRequest::create(['kind' => 'water', 'address' => 'Tartu mnt 2', 'apartment' => '5', 'qr_id' => 'W2']);

        MaintenanceRequest::attachApartmentSignatures(collect([$unsigned, $otherAddress]));
        $this->assertSame($signed->id, $unsigned->signatureSource()->id);
        $this->assertNull($otherAddress->signatureSource());

        $this->withSession($session)->get('/hooldus')
            ->assertOk()
            ->assertSee(route('maintenance.file', [$signed->id, 'signature']), false)
            ->assertSee('Allkiri (korteri,');
    }

    public function test_object_list_loads_next_rows_on_scroll(): void
    {
        for ($i = 1; $i <= 31; $i++) {
            AgrObject::create([
                'address' => sprintf('Tänav %02d', $i),
                'City' => 'Tallinn',
                'IMEI' => (string) (930000000000000 + $i),
                'dtype' => 1,
                'status' => 1,
            ]);
        }
        $session = $this->admin();

        $page = $this->withSession($session)->get('/objects')->assertOk();
        $page->assertSee('Tänav 30')->assertDontSee('Tänav 31')->assertSee('id="loadMore"', false);

        $next = $this->withSession($session)
            ->getJson('/objects?page=2', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
        $this->assertStringContainsString('Tänav 31', $next['html']);
        $this->assertNull($next['next']);
    }
}
