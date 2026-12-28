<?php

namespace App\Exports;

use App\Services\Documents\SheetDress;
use Generator;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A list of the Seller Center as a sheet: a heading that stays in sight, in the sand of the house, and one row for each line of the screen.
 *
 * What a customer or a seller wrote stays text. A name that begins with an equals sign is a name, and not a formula in the seller's sheet.
 */
final class SellerCenterSheet extends DefaultValueBinder implements FromGenerator, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithStrictNullComparison, WithStyles
{
    use Exportable;

    /**
     * @param list<string> $headings
     * @param Generator<int, list<string|int|float|null>> $rows
     */
    public function __construct(private readonly array $headings, private readonly Generator $rows)
    {
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->headings;
    }

    /** @return Generator<int, list<string|int|float|null>> */
    public function generator(): Generator
    {
        return $this->rows;
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $sheet->setRightToLeft(session('direction') === 'rtl');
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => SheetDress::SAND]]]];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (!is_string($value)) {
            return parent::bindValue($cell, $value);
        }
        $cell->setValueExplicit($value, DataType::TYPE_STRING);

        return true;
    }
}
