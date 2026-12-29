<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * The form proposes a code for each size: the first letter of every word of the name, then the size. It took the first byte, which is a letter in English and half of one in Arabic, so a
 * shop whose goods have Arabic names read marks of a broken letter in every row and saved it.
 */
final class TheCodeOfASizeBeginsWithTheLettersOfTheNameTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->plainTable(name: 'currencies', columns: 'id code symbol exchange_rate');
        DB::table('currencies')->insert(['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]);
        $this->operatingRule(key: 'system_default_currency', value: 1);
        $this->operatingRule(key: 'currency_model', value: 'single_currency');
    }

    /** @return array<string, array{string, string}> the name, and the letters its codes begin with */
    public static function names(): array
    {
        return ['in English' => ['Rose face serum', 'Rfs'], 'in Arabic' => ['سيروم الورد للوجه', 'سال'], 'in both, with a figure' => ['كريم Rose 25', 'كR2']];
    }

    #[DataProvider('names')]
    public function test_of_goods_and_of_files(string $name, string $letters): void
    {
        $form = new Request(['name' => [$name], 'lang' => ['en'], 'unit_price' => 10]);

        $sizes = app(ProductService::class)->generatePhysicalVariationCombination(request: $form, options: [], combinations: [['50ml'], ['100ml']], product: null);
        $files = app(ProductService::class)->generateDigitalVariationCombination(request: $form, combinations: ['pdf' => ['A4']], product: null);

        self::assertSame(["{$letters}-50ml", "{$letters}-100ml", "{$letters}-pdf-A4"], [...array_column($sizes, 'sku'), ...array_column($files, 'sku')]);
    }
}
