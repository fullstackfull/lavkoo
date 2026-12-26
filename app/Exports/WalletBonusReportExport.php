<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WalletBonusReportExport implements FromView, ShouldAutoSize, WithStyles
{
    use Exportable;

    /** The title and the filters stand above the totals, which take one row for each currency. */
    private const ROWS_ABOVE_THE_TOTALS = 2;

    private const LAST_COLUMN = 'H';

    /** @param array{filters: array<string, mixed>, customer: ?object, totals: list<array<string, mixed>>, bonuses: \Illuminate\Support\Collection<int, object>} $document */
    public function __construct(protected readonly array $document)
    {
    }

    public function view(): View
    {
        return view('file-exports.wallet-bonus-report', $this->document);
    }

    /** @return array<string, mixed> */
    public function styles(Worksheet $sheet): array
    {
        $head = self::ROWS_ABOVE_THE_TOTALS + count($this->document['totals']) + 1;
        $sheet->getStyle('A1:A' . ($head - 1))->getFont()->setBold(true);
        $sheet->getStyle("A{$head}:" . self::LAST_COLUMN . $head)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => 'solid', 'color' => ['rgb' => '063C93']],
        ]);

        return ['A1:' . self::LAST_COLUMN . ($head + $this->document['bonuses']->count()) => ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]]];
    }
}
