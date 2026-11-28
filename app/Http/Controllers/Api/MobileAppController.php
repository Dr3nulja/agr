<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgrObject;
use App\Models\MaintenanceRequest;
use App\Models\MobileReport;
use App\Models\ObjectTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Эндпоинты для мобильного приложения QRScannerApp
 */
class MobileAppController extends Controller
{
    // Поля, которые лежат отдельными колонками или файлами, а не в `data`
    private const MAIN_FIELDS = [
        'house_id', 'device_type', 'action_type', 'apartment', 'qr_id', 'last_reading',
        'photo_before', 'photo_after', 'signature', 'installer', 'client_uuid',
    ];

    // У Hooldus отдельными колонками ещё вид (вода/тепло), адрес и общий комментарий
    private const MAINTENANCE_FIELDS = ['kind', 'address', 'comment'];

    /**
     * Первый экран приложения: объекты, на которых контора выставила задачи.
     *
     * [{"id":1,"address":"Narva mnt 55","City":"Tallinn",
     *   "tasks":[{"device_type":"water_meter","action_type":"replace"}]}]
     */
    public function houseList()
    {
        $houses = AgrObject::query()
            ->whereHas('tasks')
            ->with(['tasks' => fn ($query) => $query->orderBy('id')])
            ->orderBy('City')
            ->orderBy('address')
            ->get(['id', 'address', 'City'])
            ->map(fn (AgrObject $object) => [
                'id' => $object->id,
                'address' => $object->address,
                'City' => $object->City,
                'tasks' => $object->tasks->map(fn ($task) => [
                    'device_type' => $task->device_type,
                    'action_type' => $task->action_type,
                ])->values(),
            ]);

        return response()->json($houses);
    }

    /**
     * Сохранение формы из приложения (application/x-www-form-urlencoded).
     * Фото и подпись приходят base64 JPEG.
     */
    public function insertDevData(Request $request)
    {
        $validator = validator($request->all(), [
            'house_id' => ['required', 'integer', Rule::exists('objects', 'id')],
            'device_type' => ['required', Rule::in(array_keys(ObjectTask::DEVICE_TYPES))],
            'action_type' => ['required', Rule::in(array_keys(ObjectTask::ACTION_TYPES))],
            'apartment' => ['nullable', 'string', 'max:50'],
            'qr_id' => ['nullable', 'string', 'max:100'],
            'last_reading' => ['nullable', 'string', 'max:50'],
            'installer' => ['nullable', 'string', 'max:100'],
            'client_uuid' => ['nullable', 'string', 'max:64'],
        ], [
            // Тексты показываются монтажнику в приложении
            'house_id.*' => 'Maja ei leitud — värskenda majade nimekirja',
            'device_type.*' => 'Vali seadme tüüp',
            'action_type.*' => 'Vali toiming',
            'apartment.max' => 'Korteri number on liiga pikk',
            'qr_id.max' => 'QR-kood on liiga pikk',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        // Повтор той же отправки (ответ потерялся по дороге) — отвечаем как в первый раз
        $clientUuid = $request->input('client_uuid') ?: null;
        if ($clientUuid && $existing = MobileReport::where('client_uuid', $clientUuid)->first()) {
            return response()->json(['status' => 'ok', 'id' => $existing->id, 'duplicate' => true]);
        }

        $report = DB::transaction(function () use ($request, $clientUuid) {
            $report = MobileReport::create([
                'object_id' => (int) $request->input('house_id'),
                'installer' => $request->input('installer') ?: null,
                'client_uuid' => $clientUuid,
                'device_type' => $request->input('device_type'),
                'action_type' => $request->input('action_type'),
                'apartment' => $request->input('apartment'),
                'qr_id' => $request->input('qr_id'),
                'last_reading' => $request->input('last_reading'),
                'data' => collect($request->except(self::MAIN_FIELDS))
                    ->filter(fn ($value) => is_scalar($value))
                    ->all(),
            ]);

            foreach (MobileReport::FILES as $field) {
                $report->{$field} = $this->storeImage($request->input($field), 'mobile_reports/' . $report->id, $field);
            }
            $report->save();

            return $report;
        });

        return response()->json(['status' => 'ok', 'id' => $report->id]);
    }

    /**
     * Кнопка «Hooldus» в приложении: вода или тепло + адрес вручную.
     */
    public function insertMaintenance(Request $request)
    {
        $validator = validator($request->all(), [
            'kind' => ['required', Rule::in(array_keys(MaintenanceRequest::KINDS))],
            'address' => ['required', 'string', 'max:255'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'installer' => ['nullable', 'string', 'max:100'],
            'client_uuid' => ['nullable', 'string', 'max:64'],
            // Форма после «вода / тепло + адрес» (приложение 1.2+); 1.1 этих полей не шлёт
            'action_type' => ['nullable', Rule::in(array_keys(ObjectTask::ACTION_TYPES))],
            'apartment' => ['nullable', 'string', 'max:50'],
            'qr_id' => ['nullable', 'string', 'max:100'],
            'last_reading' => ['nullable', 'string', 'max:50'],
        ], [
            'kind.*' => 'Vali vesi või soojus',
            'address.required' => 'Sisesta aadress',
            'address.max' => 'Aadress on liiga pikk',
            'comment.max' => 'Kommentaar on liiga pikk',
            'action_type.*' => 'Vali toiming',
            'apartment.max' => 'Korteri number on liiga pikk',
            'qr_id.max' => 'QR-kood on liiga pikk',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $clientUuid = $request->input('client_uuid') ?: null;
        if ($clientUuid && $existing = MaintenanceRequest::where('client_uuid', $clientUuid)->first()) {
            return response()->json(['status' => 'ok', 'id' => $existing->id, 'duplicate' => true]);
        }

        $maintenance = DB::transaction(function () use ($request, $clientUuid) {
            $data = collect($request->except(array_merge(self::MAIN_FIELDS, self::MAINTENANCE_FIELDS)))
                ->filter(fn ($value) => is_scalar($value))
                ->all();

            $maintenance = MaintenanceRequest::create([
                'kind' => $request->input('kind'),
                'action_type' => $request->input('action_type') ?: null,
                'address' => trim($request->input('address')),
                'apartment' => $request->input('apartment') ?: null,
                'qr_id' => $request->input('qr_id') ?: null,
                'last_reading' => $request->input('last_reading') ?: null,
                'data' => $data ?: null,
                'comment' => $request->input('comment') ?: null,
                'installer' => $request->input('installer') ?: null,
                'client_uuid' => $clientUuid,
            ]);

            foreach (MaintenanceRequest::FILES as $field) {
                $maintenance->{$field} = $this->storeImage($request->input($field), $maintenance->filesDirectory(), $field);
            }
            $maintenance->save();

            return $maintenance;
        });

        return response()->json(['status' => 'ok', 'id' => $maintenance->id]);
    }

    private function storeImage(?string $base64, string $directory, string $name): ?string
    {
        if (! $base64) {
            return null;
        }

        $binary = base64_decode(preg_replace('/\s+/', '', $base64), true);

        // Только настоящие JPEG (приложение шлёт Bitmap.compress JPEG)
        if ($binary === false || ! str_starts_with($binary, "\xFF\xD8")) {
            return null;
        }

        $path = sprintf('%s/%s.jpg', $directory, $name);
        Storage::put($path, $binary);

        return $path;
    }
}
