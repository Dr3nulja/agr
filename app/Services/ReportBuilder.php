<?php

namespace App\Services;

use App\Models\AgrObject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * XLSX-отчёты по показаниям: и для кнопок экспорта, и для отправки на почту.
 * Логотип — по настоящей компании объекта (AGR / Prem).
 */
class ReportBuilder
{
    /**
     * Водомеры: конечное / начальное показание и потребление за месяц (новое раньше старого,
     * как на странице объекта). Тепло сюда не входит — для него allocator().
     * null — у объекта нет таблиц приборов.
     */
    public function water(AgrObject $object): ?Spreadsheet
    {
        $objectId = (int) $object->id;

        if (! $this->hasTables($objectId)) {
            return null;
        }

        [$spreadsheet, $sheet] = $this->newSheet();

        $sheet->setCellValue('A3', 'krt. nr.');
        $sheet->setCellValue('B3', 'veearvesti nr.');
        $sheet->setCellValue('C3', 'Soe/külm');
        $sheet->setCellValue('D3', 'Veemõõtja lõppnäit');
        $sheet->setCellValue('E3', 'Veemõõtja algnäit');
        $sheet->setCellValue('F3', 'Kulu kuus, m3');
        $this->styleHeader($sheet, 'A3:F3');
        $this->addAddress($sheet, $object);
        $this->addLogo($sheet, $object, 'E1');

        $data = DB::table('object_' . $objectId . ' as O')
            ->leftJoin('lastdata_' . $objectId . ' as L', 'O.devid', '=', 'L.devid')
            ->select(['O.devid', 'O.id as object_row_id', 'O.location', 'O.devtype', 'L.date', 'L.value', 'L.mvalue', 'L.prevVal'])
            ->orderBy('O.id')
            ->get()
            ->filter(fn ($record) => ReadingsService::isWater((int) $record->devtype));

        $i = 5;
        foreach ($data as $Record) {
            $sheet->setCellValue('A' . $i, $Record->location);
            $sheet->setCellValue('B' . $i, $Record->devid);

            self::colorDevice($sheet, 'B' . $i, (int) $Record->devtype);
            $sheet->setCellValue('C' . $i, ['cold' => 'külm', 'hot' => 'soe'][ReadingsService::tone((int) $Record->devtype)] ?? '');

            $date = $Record->date ?? null;
            if ($date !== null && date('m', strtotime($date)) == 12 && date('m') == 1) {
                $sheet->setCellValue('D' . $i, ($Record->value ?? 0) / 1000);
                $sheet->setCellValue('E' . $i, ($Record->mvalue ?? 0) / 1000);
            } else {
                $sheet->setCellValue('D' . $i, ($Record->mvalue ?? 0) / 1000);
                $sheet->setCellValue('E' . $i, ($Record->prevVal ?? 0) / 1000);
            }

            $sheet->setCellValue('F' . $i, '=D' . $i . '-E' . $i);
            $i++;
        }

        $sheet->getStyle('A5:B' . ($i - 1))->getFont()->setBold(true);
        $sheet->getStyle('A5:B' . ($i - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('B5:B' . ($i - 1))->getNumberFormat()->setFormatCode('# ### ##0');
        $sheet->getStyle('A4:F' . ($i - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        self::setWidths($sheet, ['A' => 9, 'B' => 16, 'C' => 9, 'D' => 13, 'E' => 13, 'F' => 12]);

        return $spreadsheet;
    }

    /**
     * Аллокаторы тепла: последнее показание и месячное значение
     */
    public function allocator(AgrObject $object): ?Spreadsheet
    {
        $objectId = (int) $object->id;

        if (! $this->hasTables($objectId)) {
            return null;
        }

        [$spreadsheet, $sheet] = $this->newSheet();

        $sheet->setCellValue('A3', 'krt. nr.');
        $sheet->setCellValue('B3', 'soe nr.');
        $sheet->setCellValue('C3', 'Soemõõtja lõppnäit');
        $sheet->setCellValue('D3', 'Kulu kuus');
        $this->styleHeader($sheet, 'A3:D3');
        $this->addAddress($sheet, $object);
        $this->addLogo($sheet, $object, 'D1');

        $data = DB::table('object_' . $objectId . ' as O')
            ->leftJoin('lastdata_' . $objectId . ' as L', 'O.devid', '=', 'L.devid')
            ->where(function ($query): void {
                $query->where('O.devtype', 3)
                    ->orWhereBetween('O.devtype', [30, 39]);
            })
            ->select(['O.devid', 'O.id as object_row_id', 'O.location', 'O.devtype', 'L.date', 'L.value', 'L.mvalue'])
            ->orderBy('O.id')
            ->get();

        $i = 5;
        foreach ($data as $record) {
            $sheet->setCellValue('A' . $i, $record->location);
            $sheet->setCellValue('B' . $i, $record->devid);
            self::colorDevice($sheet, 'B' . $i, (int) $record->devtype);
            $sheet->setCellValue('C' . $i, $record->value ?? 0);
            $sheet->setCellValue('D' . $i, $record->mvalue ?? 0);
            $i++;
        }

        $sheet->getStyle('A5:B' . ($i - 1))->getFont()->setBold(true);
        $sheet->getStyle('A5:B' . ($i - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A5:D' . ($i - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        self::setWidths($sheet, ['A' => 9, 'B' => 16, 'C' => 13, 'D' => 12]);

        return $spreadsheet;
    }

    /**
     * Показания (объём) на конец каждого месяца (страница «Näidud»): квартира, прибор.
     * Адрес дома — только в шапке.
     * Тип прибора — цветом номера, месяцы — от текущего к прошлым, как на странице.
     */
    public function readings(AgrObject $object, array $devices, array $monthly, array $periods, string $title): Spreadsheet
    {
        [$spreadsheet, $sheet] = $this->newSheet();

        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $this->addAddress($sheet, $object);
        $this->addLogo($sheet, $object, 'E1');

        $periodsDesc = array_reverse($periods);
        $headers = ['Korter', 'Seadme nr', 'Viimane näit', 'Näidu kuupäev'];
        foreach ($periodsDesc as $period) {
            $headers[] = 'Näit ' . $period;
        }

        foreach ($headers as $index => $header) {
            $sheet->setCellValue([$index + 1, 3], $header);
        }
        $lastColumn = $sheet->getHighestColumn(3);
        $this->styleHeader($sheet, 'A3:' . $lastColumn . '3');

        $row = 4;
        foreach ($devices as $device) {
            $values = [
                $device['location'],
                $device['devid'],
                $device['value'],
                $device['date'] ? date('d.m.Y', strtotime($device['date'])) : '',
            ];
            foreach ($periodsDesc as $period) {
                $values[] = $monthly[$device['devid']][$period]['reading'] ?? null;
            }
            foreach ($values as $index => $value) {
                $sheet->setCellValue([$index + 1, $row], $value);
            }
            self::colorDevice($sheet, 'B' . $row, (int) $device['devtype']);
            $row++;
        }

        if ($row > 4) {
            $sheet->getStyle('A4:' . $lastColumn . ($row - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle('B4:B' . ($row - 1))->getFont()->setBold(true);
            $sheet->getStyle('C4:C' . ($row - 1))->getNumberFormat()->setFormatCode('0.000');
            if (count($headers) > 4) {
                $sheet->getStyle('E4:' . $lastColumn . ($row - 1))->getNumberFormat()->setFormatCode('0.000');
            }
        }
        self::setWidths($sheet, ['A' => 9, 'B' => 14, 'C' => 13, 'D' => 13]);
        foreach (range(5, max(5, count($headers))) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth(12);
        }

        return $spreadsheet;
    }

    /**
     * История показаний одного прибора: без логотипа, с адресом и квартирой
     */
    public function deviceHistory(AgrObject $object, array $device, array $history, ?string $from, ?string $to): Spreadsheet
    {
        [$spreadsheet, $sheet] = $this->newSheet();
        $sheet->setTitle('Ajalugu');

        $sheet->setCellValue('A1', 'Näitude ajalugu');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $day = fn (?string $date) => $date ? date('d.m.Y', strtotime($date)) : '…';
        $info = [
            'Aadress' => trim(($object->address ?? '') . ', ' . ($object->City ?? ''), ', '),
            'Korter' => $device['location'],
            'Seadme nr' => $device['devid'] . ' (' . $device['type_label'] . ')',
            'Periood' => $from || $to ? $day($from) . ' – ' . $day($to) : 'kogu ajalugu',
        ];
        $row = 2;
        foreach ($info as $label => $value) {
            $sheet->setCellValue('A' . $row, $label);
            $sheet->setCellValueExplicit('B' . $row, (string) $value, DataType::TYPE_STRING);
            $row++;
        }

        $header = ++$row;
        $sheet->setCellValue('A' . $header, 'Kuupäev');
        $sheet->setCellValue('B' . $header, $device['kind'] === ReadingsService::KIND_WATER ? 'Näit, m³' : 'Näit');
        $sheet->getStyle('A' . $header . ':B' . $header)->getFont()->setBold(true);
        foreach ($history as $entry) {
            $row++;
            $sheet->setCellValue('A' . $row, Date::PHPToExcel($entry['date']));
            $sheet->setCellValue('B' . $row, $entry['value']);
        }
        if ($row > $header) {
            $sheet->getStyle('A' . ($header + 1) . ':A' . $row)->getNumberFormat()->setFormatCode('dd.mm.yyyy hh:mm');
            $sheet->getStyle('A' . ($header + 1) . ':A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('B' . ($header + 1) . ':B' . $row)->getNumberFormat()->setFormatCode($device['scale'] > 1 ? '0.000' : '0');
        }
        $sheet->getStyle('A' . $header . ':B' . $row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        self::setWidths($sheet, ['A' => 20, 'B' => 32]);

        return $spreadsheet;
    }

    /**
     * Список объектов (выбранные на странице «Objektid»). $stats — ObjectListStats::for()
     */
    public function objectList(iterable $objects, array $stats): Spreadsheet
    {
        [$spreadsheet, $sheet] = $this->newSheet();
        $sheet->setTitle('Objektid');
        $sheet->fromArray(['ID', 'Aadress', 'Linn', 'Kirjeldus', 'Staatus', 'Paigaldaja', 'Haldur', 'Süsteem', 'Vesi / soojus', 'Seadmeid', 'Viimane ühendus', 'Esitamine', 'Vead', 'Vesi: vanad andmed', 'Soojus: vanad andmed', 'FW']);

        $row = 1;
        foreach ($objects as $object) {
            $row++;
            $data = $stats[(int) $object->id];
            $kinds = implode(' + ', array_filter([$data['water'] ? 'vesi' : '', $data['heat'] ? 'soojus' : '']));
            $values = [
                'B' => $object->address,
                'C' => $object->City,
                'D' => $object->Description,
                'E' => (int) $object->status === 1 ? 'Aktiivne' : 'Mitteaktiivne',
                'F' => AgrObject::companyDisplayName($object->Company),
                'G' => AgrObject::managerName($object->manager),
                'H' => AgrObject::systemName($object->dtype),
                'I' => $kinds,
                'L' => [AgrObject::CHECK_ALL => 'Kõik esitatud', AgrObject::CHECK_WATER => 'Vesi esitatud', AgrObject::CHECK_NONE => 'Esitamata'][$object->checkState()],
                'P' => $object->ver,
            ];
            // Текст — явно строкой: описание может начинаться с «=»
            foreach ($values as $column => $value) {
                $sheet->setCellValueExplicit($column . $row, (string) $value, DataType::TYPE_STRING);
            }
            $sheet->setCellValue('A' . $row, (int) $object->id);
            $sheet->setCellValue('J' . $row, $data['devices'] ?? (int) $object->Devqtty);
            if ($object->lastSession) {
                $sheet->setCellValue('K' . $row, Date::PHPToExcel($object->lastSession));
            }
            $sheet->setCellValue('M' . $row, $data['errors']);
            $sheet->setCellValue('N' . $row, $data['water_errors']);
            $sheet->setCellValue('O' . $row, $data['heat_errors']);
        }

        $sheet->getStyle('A1:P1')->getFont()->setBold(true);
        $sheet->getStyle('A1:P' . $row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('A1:P' . $row)->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $sheet->getStyle('K2:K' . max(2, $row))->getNumberFormat()->setFormatCode('dd.mm.yyyy hh:mm');
        $sheet->freezePane('A2');
        self::setWidths($sheet, ['A' => 7, 'B' => 28, 'C' => 14, 'D' => 40, 'E' => 14, 'F' => 11, 'G' => 9, 'H' => 10, 'I' => 14, 'J' => 10, 'K' => 17, 'L' => 14, 'M' => 8, 'N' => 13, 'O' => 13, 'P' => 9]);

        return $spreadsheet;
    }

    /**
     * Номер прибора цветом типа: külm vesi — синий, soe vesi — красный, jaotur — оранжевый
     */
    public static function colorDevice(Worksheet $sheet, string $cell, int $devtype): void
    {
        $rgb = ['cold' => '0000FF', 'hot' => 'FF0000', 'heat' => 'C55A11'][ReadingsService::tone($devtype)] ?? null;

        if ($rgb !== null) {
            $sheet->getStyle($cell)->getFont()->getColor()->setRGB($rgb);
        }
    }

    /**
     * Ширина колонок — чтобы номер прибора (8 цифр с пробелами, жирный) влезал целиком
     */
    public static function setWidths(Worksheet $sheet, array $widths): void
    {
        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    /**
     * Файл во временную папку (для вложения в письмо)
     */
    public function saveTemp(Spreadsheet $spreadsheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'agr') . '.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    public function download(Spreadsheet $spreadsheet, string $fileName)
    {
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, $fileName . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public static function fileSafe(string $value): string
    {
        return trim(preg_replace('/[^A-Za-z0-9_\-]+/', '_', $value), '_');
    }

    private function hasTables(int $objectId): bool
    {
        return Schema::hasTable('object_' . $objectId) && Schema::hasTable('lastdata_' . $objectId);
    }

    private function newSheet(): array
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Report');
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial');
        $spreadsheet->getDefaultStyle()->getFont()->setSize(10);

        return [$spreadsheet, $sheet];
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $sheet->getRowDimension('3')->setRowHeight(41);
        $sheet->getStyle($range)->getFont()->setBold(true);
        $sheet->getStyle($range)->getAlignment()->setWrapText(true);
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_MEDIUM);
    }

    private function addAddress(Worksheet $sheet, AgrObject $object): void
    {
        $sheet->setCellValue('A2', ($object->address ?? '') . ' ' . ($object->City ?? ''));
        $sheet->getStyle('A2')->getFont()->setBold(true);
    }

    private function addLogo(Worksheet $sheet, AgrObject $object, string $cell): void
    {
        $path = $object->reportLogoPath();

        if ($path === null) {
            return;
        }

        $drawing = new Drawing();
        $drawing->setName('Logo');
        $drawing->setPath($path);
        $drawing->setHeight(36);
        $drawing->setCoordinates($cell);
        $drawing->setWorksheet($sheet);
        $sheet->getRowDimension('1')->setRowHeight(30);
    }
}
