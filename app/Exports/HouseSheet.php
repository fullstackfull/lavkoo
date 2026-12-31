<?php

namespace App\Exports;

use App\Exceptions\SheetIsWrittenLater;
use App\Services\Documents\LongSheets;
use App\Services\Documents\SheetDress;
use App\Services\Documents\SheetPicture;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * A sheet whose page says what stands in it and whose look is the one every sheet of the platform wears.
 *
 * What a page writes stays text until the dress knows it for a figure or a day: a name that begins with an equals sign is a name, and a telephone number
 * keeps its plus.
 */
abstract class HouseSheet extends DefaultValueBinder implements FromView, WithCustomValueBinder, WithEvents
{
    use Exportable;

    /** @param bool $isCsv such a file keeps what a cell shows and not what stands behind it */
    public function __construct(protected readonly mixed $data, protected readonly bool $isCsv = false)
    {
        $lines = max([0, ...array_map(count(...), array_filter([$data, ...array_values(is_array($data) ? $data : [])], is_countable(...)))]);
        throw_if(app(LongSheets::class)->leavesForLater(request: request(), lines: $lines), new SheetIsWrittenLater(lines: $lines));
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (!is_string($value)) {
            return parent::bindValue($cell, $value);
        }
        $cell->setValueExplicit($value, DataType::TYPE_STRING);

        return true;
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => fn (AfterSheet $event) => (new SheetDress(sheet: $event->sheet->getDelegate(), pictures: $this->pictures(), isCsv: $this->isCsv))->wear(),
        ];
    }

    /** @return list<SheetPicture> one for each row of the table, in its order, or none */
    protected function pictures(): array
    {
        return [];
    }
}
