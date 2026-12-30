<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgrObject extends Model
{
    // Компания-установщик: в списках, фильтре и отчётах (логотип) — отдельно
    public const COMPANIES = [1 => 'AGR', 2 => 'Prem'];

    public const SYSTEMS = [1 => 'Apator', 2 => 'Siemens', 3 => 'Elekter', 4 => 'LoRa'];

    public const MANAGERS = [1 => 'IRA', 2 => 'KAT', 3 => 'REG', 4 => 'NAT'];

    // Состояние сдачи данных: ничего / вода сдана, тепло ещё нет / сдано всё (selDate)
    public const CHECK_NONE = 'none';
    public const CHECK_WATER = 'water';
    public const CHECK_ALL = 'all';

    protected $table = 'objects';

    // В таблице старой системы нет created_at / updated_at
    public $timestamps = false;

    protected $fillable = [
        'address',
        'City',
        'GSMNR',
        'GSMNR2',
        'IMEI',
        'IMEI2',
        'Contact',
        'Description',
        'Description2',
        'Company',
        'dtype',
        'status',
        'Devqtty',
        'RadioDevQty',
        'MainRadio',
        'GSMSERIAL',
        'GSMSERIAL2',
        'pin1',
        'pin2',
        'puk1',
        'puk2',
        'KeyCode',
        'manager',
        'packet',
        'traffic',
        'callCnt',
        'summ',
        'ver',
        'lastSession',
        'selDate',
        'lat',
        'lon',
        'saveHval',
        'm2_andur',
        'dataToPage',
        'AddFee',
        'fee',
        'kuluM2',
        'AlgLopp',
        'report_emails',
    ];

    protected $casts = [
        'lastSession' => 'datetime',
        'selDate' => 'datetime',
        'water_checked_at' => 'datetime',
        'heat_checked_at' => 'datetime',
        'saveHval' => 'boolean',
        'dataToPage' => 'boolean',
    ];

    public function installData(): HasMany
    {
        return $this->hasMany(ObjectInstallData::class, 'oid');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ObjectTask::class, 'object_id');
    }

    public function mobileReports(): HasMany
    {
        return $this->hasMany(MobileReport::class, 'object_id');
    }

    public function simCards(): HasMany
    {
        return $this->hasMany(SimCard::class, 'object_id')->orderBy('slot');
    }

    public function csqLogs(): HasMany
    {
        return $this->hasMany(Csq::class, 'object');
    }

    /**
     * Название компании для списков и страниц: AGR / Prem
     */
    public static function companyDisplayName($company): string
    {
        if (isset(self::COMPANIES[(int) $company])) {
            return self::COMPANIES[(int) $company];
        }

        return $company ? 'Installer #' . $company : '—';
    }

    public static function managerName($manager): string
    {
        return self::MANAGERS[(int) $manager] ?? '—';
    }

    /**
     * Логотип для отчётов — по настоящей компании объекта (public/img/logo-agr.png, logo-prem.png)
     */
    public function reportLogoPath(): ?string
    {
        $name = (int) $this->Company === 2 ? 'prem' : 'agr';
        $path = public_path('img/logo-' . $name . '.png');

        return is_file($path) ? $path : null;
    }

    public function checkState(): string
    {
        if ($this->selDate) {
            return self::CHECK_ALL;
        }

        return $this->water_checked_at ? self::CHECK_WATER : self::CHECK_NONE;
    }

    /**
     * Вторая строка в списке объектов: город и описание в одну строку
     */
    public function listSubtitle(): string
    {
        $description = preg_replace('/\s*\R\s*/u', ' · ', trim((string) $this->Description)) ?? '';

        return implode(' · ', array_filter([
            trim((string) $this->City),
            $description,
            (int) $this->status === 2 ? 'mitteaktiivne' : '',
        ], fn ($part) => $part !== ''));
    }

    /**
     * Давность связи: [тон good|warn|bad, текст]. $minutes — сколько прошло, null — связи не было
     */
    public static function connectionAge(?int $minutes): array
    {
        if ($minutes === null) {
            return ['bad', 'pole olnud'];
        }

        $minutes = max(0, $minutes);
        $days = intdiv($minutes, 1440);

        return match (true) {
            $minutes < 1 => ['good', 'äsja'],
            $minutes < 60 => ['good', $minutes . ' min tagasi'],
            $days < 1 => ['good', intdiv($minutes, 60) . ' h tagasi'],
            default => [$days < 7 ? 'warn' : 'bad', $days . ($days === 1 ? ' päev tagasi' : ' päeva tagasi')],
        };
    }

    public static function systemName($dtype): string
    {
        return self::SYSTEMS[(int) $dtype] ?? (string) $dtype;
    }

    /**
     * Адреса для отчётов: через запятую (точка с запятой и пробелы тоже годятся)
     */
    public static function parseEmails(?string $emails): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $emails))
            ->map(fn ($email) => trim($email))
            ->filter()
            ->unique(fn ($email) => mb_strtolower($email))
            ->values()
            ->all();
    }

    public function reportEmails(): array
    {
        return self::parseEmails($this->report_emails);
    }
}
