<?php

namespace App\Http\Controllers\Concerns;

use App\Models\MobileReport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Общее для Excel-отчётов из приложения: Paigaldus (MobileReport) и Hooldus (MaintenanceRequest)
 */
trait ExportsAppReports
{
    private static array $photoColumns = ['photo_before' => 'Foto enne', 'photo_after' => 'Foto pärast', 'signature' => 'Allkiri'];

    /**
     * Миниатюры фото и подписи в ячейки строки. Временные файлы удаляет вызывающий — после записи Excel.
     */
    private function embedPhotos(Worksheet $sheet, int $row, int $column, $report, array &$tempFiles): void
    {
        foreach (array_keys(self::$photoColumns) as $file) {
            $path = $file === 'signature' ? $report->signatureSource()?->signature : $report->{$file};
            $thumb = $this->thumbnail($path, $file === 'signature' ? 300 : 160);
            if ($thumb) {
                $tempFiles[] = $thumb;
                $drawing = new Drawing();
                $drawing->setPath($thumb);
                $drawing->setHeight(100);
                if ($drawing->getWidth() > 260) {
                    $drawing->setWidth(260);
                }
                $drawing->setCoordinates(Coordinate::stringFromColumnIndex($column) . $row);
                $drawing->setOffsetX(4);
                $drawing->setOffsetY(4);
                $drawing->setWorksheet($sheet);
            }
            $column++;
        }
        $sheet->getRowDimension($row)->setRowHeight(82);
    }

    /**
     * Колонки полей формы для Excel: только встретившиеся, в порядке формы приложения.
     */
    private function fieldColumns(Collection $reports): array
    {
        $order = array_flip(array_keys(MobileReport::FIELDS));
        $columns = [];

        foreach ($reports as $report) {
            foreach ($report->fields() as $key => [$label]) {
                $columns[$key] = $label;
            }
        }

        uksort($columns, function ($a, $b) use ($order) {
            $rank = function ($key) use ($order) {
                $base = preg_replace('/_comment$/', '', $key);
                if (isset($order[$key])) {
                    return $order[$key] * 2;
                }

                return isset($order[$base]) ? $order[$base] * 2 + 1 : 100000;
            };

            return $rank($a) <=> $rank($b);
        });

        return $columns;
    }

    /**
     * Уменьшенная копия фото во временный файл (оригиналы 600×800 раздули бы Excel)
     */
    private function thumbnail(?string $path, int $maxSide): ?string
    {
        // Без расширения GD на сервере Excel выгружается без картинок, а не падает
        if (! $path || ! function_exists('imagecreatefromstring') || ! Storage::exists($path)) {
            return null;
        }

        $image = @imagecreatefromstring(Storage::get($path));
        if (! $image) {
            return null;
        }

        $scale = min(1, $maxSide / max(imagesx($image), imagesy($image)));
        $thumb = imagescale($image, max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)));
        $base = tempnam(sys_get_temp_dir(), 'agr_thumb_');
        @unlink($base);
        $file = $base . '.jpg';
        imagejpeg($thumb, $file, 80);

        return $file;
    }

    private function date(?string $value): ?string
    {
        return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
    }
}
