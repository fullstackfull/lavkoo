<?php

namespace App\Services\Documents;

use App\Services\Localization\AmountInWords;
use Maatwebsite\Excel\Files\TemporaryFile;
use Maatwebsite\Excel\Writer;

/** Writes every sheet and every CSV file of the shop, with its amounts as a program reads them: a file does not change with the language of whoever asked for it. */
class SheetWriter extends Writer
{
    /** @param object $export */
    public function export($export, string $writerType): TemporaryFile
    {
        return app(AmountInWords::class)->asAFileKeepsThem(callback: fn (): TemporaryFile => parent::export($export, $writerType));
    }
}
