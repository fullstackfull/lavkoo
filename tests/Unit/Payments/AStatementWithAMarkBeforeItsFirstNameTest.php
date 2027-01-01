<?php

namespace Tests\Unit\Payments;

use App\Services\Payments\StatementSheet;
use PHPUnit\Framework\TestCase;

/** A program that writes UTF-8 may put a mark before the first letter and quotes around every name. The first column is still a column. */
class AStatementWithAMarkBeforeItsFirstNameTest extends TestCase
{
    public function test_the_first_column_is_found_behind_the_mark(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($file, "\u{FEFF}\"awb\",\"cod_amount\"\n\"123\",\"40\"\n");
        try {
            $sheet = StatementSheet::read(file: $file, columns: ['shipment' => ['awb'], 'cash' => ['cod_amount']]);
        } finally {
            unlink($file);
        }

        $this->assertSame([['shipment' => '123', 'cash' => '40', 'line' => 2]], $sheet['lines'] ?? null);
    }
}
