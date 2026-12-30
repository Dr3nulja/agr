<?php

namespace App\Http\Controllers;

use App\Services\Legacy\LegacyObjectsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SoeReportController extends Controller
{
    public function csv(int $objectId, Request $request, LegacyObjectsService $legacyObjectsService): StreamedResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $report = $legacyObjectsService->calculateSoeCosts($objectId, $data['kuu'], $data['maks']);

        if ($error = $this->missingData($report)) {
            return redirect()->route('objects.soe', $objectId)->with('error', $error);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Korteri nr.');
        $sheet->setCellValue('B1', 'Anduri number');
        $sheet->setCellValue('C1', 'Radiaatori voimsus');
        $sheet->setCellValue('D1', 'Koefitsient');
        $sheet->setCellValue('E1', 'Algnait');
        $sheet->setCellValue('F1', 'Loppnait');
        $sheet->setCellValue('G1', 'Anduri lugem');
        $sheet->setCellValue('H1', 'Korrutis (C x D x G)');

        $row = 2;

        foreach ($report['flats'] as $flat) {
            foreach ($flat['devices'] as $device) {
                $sheet->setCellValue('A' . $row, $flat['location']);
                $sheet->setCellValue('B' . $row, $device['devid']);
                $sheet->setCellValue('C' . $row, $device['power']);
                $sheet->setCellValue('D' . $row, $device['cof']);
                $sheet->setCellValue('E' . $row, $device['min']);
                $sheet->setCellValue('F' . $row, $device['max']);
                $sheet->setCellValue('G' . $row, $device['diff']);
                $sheet->setCellValue('H' . $row, round($device['consumption'], 2));
                $row++;
            }
        }

        $fileName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $report['address']) . '_soe';
        $writer = new Csv($spreadsheet);
        $writer->setDelimiter(';');
        $writer->setEnclosure('');
        $writer->setLineEnding("\r\n");

        return response()->streamDownload(static function () use ($writer): void {
            $writer->save('php://output');
        }, $fileName . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx(int $objectId, Request $request, LegacyObjectsService $legacyObjectsService): StreamedResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $report = $legacyObjectsService->calculateSoeCosts($objectId, $data['kuu'], $data['maks']);

        if ($error = $this->missingData($report)) {
            return redirect()->route('objects.soe', $objectId)->with('error', $error);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('SOE Report');
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $sheet->setCellValue('A1', $report['address'] . ' ' . $report['city']);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $sheet->setCellValue('A2', 'Month: ' . $report['month'] . '   Payment: ' . number_format($report['payment'], 2));
        $sheet->setCellValue('A3', 'm2 cost budget: ' . number_format($report['m2_cost'], 2) . '   sensor cost budget: ' . number_format($report['andur_cost'], 2));

        $headerRow = 5;
        $sheet->setCellValue('A' . $headerRow, 'Apartment');
        $sheet->setCellValue('B' . $headerRow, 'Size m2');
        $sheet->setCellValue('C' . $headerRow, 'm2 share');
        $sheet->setCellValue('D' . $headerRow, 'Sensor share');
        $sheet->setCellValue('E' . $headerRow, 'Total');
        $sheet->getStyle('A' . $headerRow . ':E' . $headerRow)->getFont()->setBold(true);
        $sheet->getStyle('A' . $headerRow . ':E' . $headerRow)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_MEDIUM);

        $row = $headerRow + 1;

        foreach ($report['flats'] as $flat) {
            $sheet->setCellValue('A' . $row, $flat['location']);
            $sheet->setCellValue('B' . $row, $flat['size']);
            $sheet->setCellValue('C' . $row, round($flat['m2_value'], 2));
            $sheet->setCellValue('D' . $row, round($flat['sensor_value'], 2));
            $sheet->setCellValue('E' . $row, round($flat['total'], 2));
            $row++;
        }

        $sheet->setCellValue('A' . $row, 'Total');
        $sheet->getStyle('A' . $row)->getFont()->setBold(true);
        $sheet->setCellValue('B' . $row, $report['grand']['m2']);
        $sheet->setCellValue('C' . $row, round($report['grand']['m2_cost'], 2));
        $sheet->setCellValue('D' . $row, round($report['grand']['sensor_cost'], 2));
        $sheet->setCellValue('E' . $row, round($report['grand']['total'], 2));
        $sheet->getStyle('A' . ($headerRow + 1) . ':E' . $row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        if ($report['separate_sheets']) {
            foreach ($report['flats'] as $flat) {
                $this->fillFlatSheet($spreadsheet->createSheet(), $report, $flat);
            }
            $spreadsheet->setActiveSheetIndex(0);
        }

        $fileName = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $report['address']) . '_soe_' . $report['month'];
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(static function () use ($writer): void {
            $writer->save('php://output');
        }, $fileName . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Лист квартиры («Eraldi leht»): расчёт, Lisatasu и радиаторы — в тех же ячейках,
     * что в старой системе (soe.class.php, FillXLS)
     */
    private function fillFlatSheet(Worksheet $sheet, array $report, array $flat): void
    {
        $sheet->setTitle($this->flatSheetTitle($sheet, (string) $flat['location']));

        $month = (int) $report['month'];
        $year = (int) date('Y') - ($month === 12 && (int) date('n') === 1 ? 1 : 0);
        $period = '01-' . date('t.m.Y', mktime(0, 0, 0, $month, 1, $year));
        $devices = $flat['devices'];
        $units = array_sum(array_column($devices, 'consumption'));
        $total = $flat['total'] + $flat['fee_value'];

        $sheet->setCellValue('A1', 'Küttekulu arvestus');
        $sheet->setCellValue('E1', 'Korter');
        $sheet->setCellValueExplicit('F1', (string) $flat['location'], DataType::TYPE_STRING);
        $sheet->setCellValue('E3', 'Pindala, m2');
        $sheet->setCellValue('F3', $flat['size']);
        $sheet->setCellValue('A4', 'Aadress');
        $sheet->setCellValue('B4', $report['address']);
        $sheet->setCellValue('E5', 'Koostatud');
        $sheet->setCellValue('F5', date('d.m.Y'));
        $sheet->setCellValue('A6', 'Periood');
        $sheet->setCellValue('B6', $period);

        $sheet->fromArray(['Maja küttekulu', null, $period, null, null, $report['payment']], null, 'A8', true);
        $sheet->fromArray(['m2 järgi', $report['m2_percent'] / 100, null, $report['m2_cost']], null, 'A9', true);
        $sheet->fromArray(['Jaoturite järgi', (100 - $report['m2_percent']) / 100, null, $report['andur_cost']], null, 'A10', true);

        $sheet->fromArray(['Korteri kulu', null, 'Periood', 'Kogus', 'Hind, €', 'Summa, €'], null, 'A13');
        $sheet->fromArray(['Jaoturite järgi', null, $period, $units, $report['one_pips_price'], $flat['sensor_value']], null, 'A14', true);
        $sheet->fromArray(['m2 järgi', null, $period, $flat['size'], $report['one_m2_price'], $flat['m2_value']], null, 'A15', true);
        if ($report['fee'] !== null) {
            $sheet->fromArray(['Lisatasu (arvestusteenus)', null, $period, count($devices), $report['fee'], $flat['fee_value']], null, 'A16', true);
        }
        $sheet->setCellValue('G17', '€ / m2');
        $sheet->setCellValue('A18', 'Kokku');
        $sheet->setCellValue('F18', $total);
        $sheet->setCellValue('G18', $flat['size'] > 0 ? $total / $flat['size'] : 0);

        $sheet->fromArray(['Radiaator', 'Jaoturi nr', 'Periood', 'Algnäit', 'Lõppnäit', 'Vahe', 'Võimsus', 'Koefitsient', 'Ühikud', 'Summa, €'], null, 'A21');
        $row = 22;
        foreach ($devices as $index => $device) {
            $sheet->fromArray([
                'Radiaator ' . ($index + 1), $device['devid'], $period, $device['min'], $device['max'], $device['diff'],
                $device['power'], $device['cof'], $device['consumption'], $device['consumption'] * $report['one_pips_price'],
            ], null, 'A' . $row, true);
            if ($device['diff'] < 0) {
                $sheet->getStyle('F' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FF0000');
            }
            $row++;
        }
        $sheet->setCellValue('A' . $row, 'Kokku');
        $sheet->setCellValue('I' . $row, $units);
        $sheet->setCellValue('J' . $row, $flat['sensor_value']);

        foreach (['A1:F1', 'A13:F13', 'A18:G18', 'A21:J21', 'A' . $row . ':J' . $row] as $range) {
            $sheet->getStyle($range)->getFont()->setBold(true);
        }
        foreach (['A8:F10', 'A13:F16', 'A21:J' . $row] as $range) {
            $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }
        $sheet->getStyle('B9:B10')->getNumberFormat()->setFormatCode('0%');
        foreach (['F8', 'D9:D10', 'F14:F16', 'F18:G18', 'I22:J' . $row] as $range) {
            $sheet->getStyle($range)->getNumberFormat()->setFormatCode('0.00');
        }
        $sheet->getStyle('D14')->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle('E14:E16')->getNumberFormat()->setFormatCode('0.0000');
        foreach (['A' => 26, 'B' => 14, 'C' => 18, 'D' => 11, 'E' => 12, 'F' => 12, 'G' => 10, 'H' => 12, 'I' => 10, 'J' => 11] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
    }

    // Имя листа в Excel: до 31 знака, без []:*?/\ и без повторов
    private function flatSheetTitle(Worksheet $sheet, string $location): string
    {
        $base = 'Korter ' . mb_substr(str_replace(['[', ']', ':', '*', '?', '/', '\\', "'"], '-', $location), 0, 18);
        $title = $base;
        for ($i = 2; $sheet->getParent()->getSheetByName($title) !== null; $i++) {
            $title = $base . ' (' . $i . ')';
        }

        return $title;
    }

    /**
     * Чего не хватает для расчёта: без этого файл получался пустым или без доли тепла, и причины видно не было
     */
    private function missingData(array $report): ?string
    {
        return match (true) {
            $report['flats'] === [] => 'Arvutada ei saa: korterite nimekiri puudub. Lisa korterid lehel „Korterid ja radiaatorid“.',
            $report['m2_cost'] > 0 && $report['grand']['m2'] <= 0 => 'Arvutada ei saa: korterite pindalad puuduvad.',
            $report['andur_cost'] > 0 && $report['one_pips_price'] <= 0 => 'Arvutada ei saa: jaoturite kulu on 0. Kontrolli jaoturite näite ja radiaatorite võimsust / koefitsienti lehel „Korterid ja radiaatorid“.',
            default => null,
        };
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'maks' => ['required', 'numeric', 'min:0.01'],
            'kuu' => ['required', 'integer', 'between:1,12'],
        ]);
    }
}
