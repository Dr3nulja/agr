<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsAppReports;
use App\Models\MaintenanceRequest;
use App\Models\MobileReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Вкладка «Hooldus»: заявки на обслуживание из мобильного приложения
 */
class MaintenanceController extends Controller
{
    use ExportsAppReports;

    private const STATES = ['open' => 'Avatud', 'done' => 'Tehtud', 'all' => 'Kõik'];

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $requests = $this->filtered($filters)->latest('id')->paginate(50)->withQueryString();
        // Подпись одна на квартиру (адрес + квартира): записи без неё показывают общую
        MaintenanceRequest::attachApartmentSignatures($requests->getCollection());

        return view('maintenance.index', [
            'requests' => $requests,
            'filters' => $filters,
            'query' => array_filter($filters),
            'states' => self::STATES,
            'openCount' => MaintenanceRequest::whereNull('done_at')->count(),
        ]);
    }

    /**
     * Отчёт для печати / «Сохранить как PDF»: те же фильтры, что на странице, или одна запись (?id=)
     */
    public function print(Request $request): View
    {
        $filters = $this->filters($request);
        $items = $this->reportItems($request, $filters);

        return view('maintenance.print', [
            'items' => $items,
            'filters' => $filters,
            'single' => $request->filled('id'),
            'addresses' => $items->groupBy(fn (MaintenanceRequest $item) => self::addressKey($item->address)),
            'stateLabel' => self::STATES[$filters['state']],
        ]);
    }

    /**
     * Excel: строка = запись. С ?photos=1 — миниатюры фото и подписи прямо в ячейках.
     */
    public function xlsx(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $items = $this->reportItems($request, $filters);
        $withPhotos = $request->boolean('photos');

        $fieldColumns = $this->fieldColumns($items);
        $headers = array_merge(
            ['Kuupäev', 'Liik', 'Aadress', 'Korter', 'Toiming', 'QR-kood', 'Kommentaar', 'Paigaldaja', 'Staatus', 'Tehtud'],
            array_values($fieldColumns)
        );
        if ($withPhotos) {
            $headers = array_merge($headers, array_values(self::$photoColumns));
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Hooldus');
        $sheet->setCellValue('A1', 'Hoolduse aruanne');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', 'Kirjeid: ' . $items->count() . ' · Koostatud ' . now()->format('d.m.Y H:i'));
        $sheet->fromArray($headers, null, 'A4');
        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle('A4:' . $lastColumn . '4')->getFont()->setBold(true);
        $sheet->freezePane('A5');

        $tempFiles = [];
        $row = 5;
        foreach ($items as $item) {
            $fields = $item->fields();
            $values = [
                $item->created_at?->format('d.m.Y H:i'),
                $item->kindLabel(),
                $item->address,
                $item->apartment,
                $item->actionLabel(),
                $item->qr_id,
                $item->comment,
                $item->installer,
                $item->done_at ? 'Tehtud' : 'Avatud',
                $item->done_at?->format('d.m.Y'),
            ];
            foreach (array_keys($fieldColumns) as $key) {
                $values[] = $fields[$key][1] ?? '';
            }
            // Строкой: номера не теряют нули, а текст из приложения не станет формулой
            foreach ($values as $index => $value) {
                $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($index + 1) . $row, (string) $value, DataType::TYPE_STRING);
            }
            if ($withPhotos) {
                $this->embedPhotos($sheet, $row, count($values) + 1, $item, $tempFiles);
            }
            $row++;
        }

        foreach (range(1, count($headers)) as $index) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }
        $sheet->getColumnDimension('G')->setAutoSize(false)->setWidth(45);
        if ($withPhotos) {
            $first = count($headers) - count(self::$photoColumns) + 1;
            foreach ([12, 12, 36] as $offset => $width) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($first + $offset))->setAutoSize(false)->setWidth($width);
            }
        }
        $sheet->getStyle('A5:' . $lastColumn . max(5, $row - 1))->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(static function () use ($writer, $tempFiles): void {
            $writer->save('php://output');
            array_map('unlink', array_filter($tempFiles, 'is_file'));
        }, 'Hooldus_' . now()->format('Y-m-d') . '.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function filters(Request $request): array
    {
        $state = $request->input('state');
        $kind = $request->input('kind');
        $address = $request->input('address');

        return [
            'state' => is_string($state) && isset(self::STATES[$state]) ? $state : 'open',
            'kind' => is_string($kind) && isset(MaintenanceRequest::KINDS[$kind]) ? $kind : null,
            'address' => is_string($address) ? trim($address) : '',
            'from' => $this->date($request->input('from')),
            'to' => $this->date($request->input('to')),
        ];
    }

    private function filtered(array $filters): Builder
    {
        return MaintenanceRequest::query()
            ->when($filters['kind'], fn ($query, $kind) => $query->where('kind', $kind))
            ->when($filters['state'] === 'open', fn ($query) => $query->whereNull('done_at'))
            ->when($filters['state'] === 'done', fn ($query) => $query->whereNotNull('done_at'))
            ->when($filters['address'] !== '', fn ($query) => $query->where('address', 'like', '%' . addcslashes($filters['address'], '%_\\') . '%'))
            ->when($filters['from'], fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'], fn ($query, $to) => $query->whereDate('created_at', '<=', $to));
    }

    /**
     * Записи отчёта по порядку: адрес, квартира, время
     */
    private function reportItems(Request $request, array $filters): Collection
    {
        $items = $request->filled('id')
            ? MaintenanceRequest::whereKey((int) $request->input('id'))->get()
            : $this->filtered($filters)->orderBy('created_at')->orderBy('id')->get();
        abort_if($request->filled('id') && $items->isEmpty(), 404);

        MaintenanceRequest::attachApartmentSignatures($items);

        return $items
            ->sortBy(fn (MaintenanceRequest $item) => self::addressKey($item->address) . '|' . MobileReport::apartmentSortKey($item->apartment))
            ->values();
    }

    // Адрес вписывают вручную: регистр и лишние пробелы не должны делить дом на два
    private static function addressKey(?string $address): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $address)));
    }

    public function toggleDone($maintenance)
    {
        $maintenance = MaintenanceRequest::findOrFail($maintenance);
        $maintenance->done_at = $maintenance->done_at ? null : now();
        $maintenance->save();

        $this->logAction(sprintf('Maintenance #%d marked %s', $maintenance->id, $maintenance->done_at ? 'done' : 'open'));

        return back()->with('success', $maintenance->done_at ? 'Märgitud tehtuks' : 'Märgitud avatuks');
    }

    /**
     * Фото/подпись Hooldus. Файлы не публичные: подписи владельцев — личные данные.
     */
    public function file($maintenance, string $file)
    {
        abort_unless(in_array($file, MaintenanceRequest::FILES, true), 404);

        $maintenance = MaintenanceRequest::findOrFail($maintenance);
        $path = $maintenance->{$file};

        abort_unless($path && Storage::exists($path), 404);

        return Storage::response($path);
    }

    public function destroy($maintenance)
    {
        $maintenance = MaintenanceRequest::findOrFail($maintenance);
        Storage::deleteDirectory($maintenance->filesDirectory());
        $maintenance->delete();
        $this->logAction(sprintf('Deleted maintenance #%d (%s)', $maintenance->id, $maintenance->address));

        return back()->with('success', 'Hoolduse kirje kustutatud');
    }
}
