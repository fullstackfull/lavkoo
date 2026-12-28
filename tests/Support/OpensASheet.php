<?php

namespace Tests\Support;

use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Files\Filesystem;
use Maatwebsite\Excel\QueuedWriter;
use Maatwebsite\Excel\Reader;
use Maatwebsite\Excel\Writer;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Reads a sheet as the person reads it who opened the file: an amount is a number inside, and "SAR 10.00" on the screen. */
trait OpensASheet
{
    /** The real file behind an export, also where the facade is faked. */
    protected function opened(object $export): Worksheet
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($path, (new Excel(app(Writer::class), app(QueuedWriter::class), app(Reader::class), app(Filesystem::class)))->raw($export, Excel::XLSX));

        try {
            return IOFactory::load($path)->getActiveSheet();
        } finally {
            unlink($path);
        }
    }

    protected function shownIn(Worksheet $sheet, string $cell): string
    {
        return (string) $sheet->getCell($cell)->getFormattedValue();
    }
}
