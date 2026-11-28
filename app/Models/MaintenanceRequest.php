<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Hooldus: заявка на обслуживание из мобильного приложения.
 * Вода или тепло + адрес вручную, дальше (с версии 1.2) — та же форма, что при установке.
 */
class MaintenanceRequest extends Model
{
    public const KINDS = [
        'water' => 'Vesi',
        'heat' => 'Soojus',
    ];

    // Вода — водомер, тепло — распределитель: от этого зависят поля формы
    public const KIND_DEVICE = [
        'water' => 'water_meter',
        'heat' => 'allocator',
    ];

    public const FILES = MobileReport::FILES;

    protected $table = 'maintenance_requests';

    protected $fillable = [
        'kind',
        'action_type',
        'address',
        'apartment',
        'qr_id',
        'last_reading',
        'data',
        'photo_before',
        'photo_after',
        'signature',
        'comment',
        'installer',
        'client_uuid',
        'done_at',
    ];

    protected $casts = [
        'data' => 'array',
        'done_at' => 'datetime',
    ];

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function actionLabel(): ?string
    {
        return $this->action_type ? (ObjectTask::ACTION_TYPES[$this->action_type] ?? $this->action_type) : null;
    }

    public function filesDirectory(): string
    {
        return 'maintenance/' . $this->id;
    }

    /**
     * Есть ли что показать кроме адреса и комментария (заявки из 1.1 — только они)
     */
    public function hasForm(): bool
    {
        return $this->apartment || $this->qr_id || $this->photo_before || $this->photo_after
            || $this->signature || ! empty($this->data);
    }

    /**
     * Поля формы с подписями — так же, как у отчётов установки
     */
    public function fields(): array
    {
        $report = new MobileReport([
            'device_type' => self::KIND_DEVICE[$this->kind] ?? null,
            'action_type' => $this->action_type,
            'last_reading' => $this->last_reading,
            'data' => $this->data ?? [],
        ]);

        return $report->fields();
    }
}
