<?php

namespace Tests\Unit\Storefront;

use App\Services\Storefront\StorefrontCountry;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The one rule behind "a storefront is not its country": which country a storefront stands in, and when an entry that names one is believed.
 *
 * What the rule changes in the shop is proved through a real checkout by {@see \Tests\Feature\Storefront\AStorefrontIsNotItsCountryTest}. Here it is held at its
 * edges, because a rule that believed one entry too many would hand a shop another country's company, wallet and tax setup.
 */
class StorefrontCountryTest extends TestCase
{
    private const THE_SIX = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    public function test_a_countrys_own_shop_is_its_own_country_and_so_is_a_code_nobody_configured(): void
    {
        foreach ([...self::THE_SIX, 'EG', 'XB'] as $code) {
            $this->assertSame($code, StorefrontCountry::of($code));
            $this->assertSame([$code], StorefrontCountry::storefrontsIn($code), 'a country is always asked for by its own code, configured or not');
            $this->assertFalse(StorefrontCountry::isASecondShop($code));
            $this->assertNull(StorefrontCountry::refusalToFileUnder($code));
            $this->assertNull(StorefrontCountry::namedInVainBy($code));
        }

        $this->assertSame(self::THE_SIX, StorefrontCountry::served());
        $this->assertSame('KW', StorefrontCountry::of(' kw '));
    }

    public function test_a_second_shop_stands_in_the_country_its_entry_names(): void
    {
        $this->configure('XA', ['country' => 'sa']);

        $this->assertSame('SA', StorefrontCountry::of(' xa '));
        $this->assertTrue(StorefrontCountry::isASecondShop('XA'));
        $this->assertFalse(StorefrontCountry::isASecondShop('SA'), 'the country\'s own shop is not a second one');
        $this->assertSame(['SA', 'XA'], StorefrontCountry::storefrontsIn('SA'), 'the country\'s own shop comes first');
        $this->assertSame(['XA'], StorefrontCountry::storefrontsIn('XA'), 'and no shop stands in a shop');
        $this->assertSame(self::THE_SIX, StorefrontCountry::served(), 'a second shop adds no country');
        $this->assertNull(StorefrontCountry::namedInVainBy('XA'));
        $this->assertSame('XA is a second shop in SA, and this is kept once for the country: file it under SA.', StorefrontCountry::refusalToFileUnder('xa'));
    }

    /** @return array<string, array{0: string, 1: mixed, 2?: array<string, mixed>}> the key of an entry, the country it names, and what else its entry says */
    public static function entriesThatCannotBeTrue(): array
    {
        return [
            'a country names another: it would lose its own company and wallet' => ['AE', 'SA', ['currency' => 'SAR']],
            'a code ISO may give to a country' => ['ZZ', 'SA'],
            'a country the platform has no shop in' => ['XA', 'EG'],
            'a country of another currency: its wallet is other money' => ['XA', 'KW'],
            'another second shop' => ['XA', 'XB'],
            'itself' => ['XA', 'XA'],
            'nothing' => ['XA', ''],
            'no name at all' => ['XA', ['SA']],
        ];
    }

    /** @param array<string, mixed> $entry */
    #[DataProvider('entriesThatCannotBeTrue')]
    public function test_an_entry_that_cannot_be_true_is_read_as_if_it_named_no_country(string $storefront, mixed $country, array $entry = []): void
    {
        $this->configure('XB', ['country' => 'SA']);
        $this->configure($storefront, $entry + ['country' => $country]);

        $this->assertSame($storefront, StorefrontCountry::of($storefront));
        $this->assertFalse(StorefrontCountry::isASecondShop($storefront));
        $this->assertNotContains($storefront, StorefrontCountry::storefrontsIn('SA'), 'so nothing of Saudi Arabia is shown to it');
        $this->assertSame($country === $storefront ? null : (is_string($country) ? $country : 'array'), StorefrontCountry::namedInVainBy($storefront), 'and whoever wrote it can be told');
    }

    /** The query of a country with one shop is the one every reader of these tables ran before a second shop was possible. */
    public function test_the_rows_of_a_country_are_the_rows_of_every_shop_in_it(): void
    {
        $rowsOf = static fn (string $country) => StorefrontCountry::onlyRowsOf(country: $country, rows: DB::table('orders'), column: 'storefront_country');

        $this->assertSame(DB::table('orders')->where('storefront_country', 'SA')->toRawSql(), $rowsOf('SA')->toRawSql());

        $this->configure('XA', ['country' => 'SA']);

        $this->assertSame(DB::table('orders')->whereIn('storefront_country', ['SA', 'XA'])->toRawSql(), $rowsOf('SA')->toRawSql());
        $this->assertSame(DB::table('orders')->where('storefront_country', 'KW')->toRawSql(), $rowsOf('KW')->toRawSql());
    }

    /** @param array<string, mixed> $entry */
    private function configure(string $storefront, array $entry): void
    {
        config(["gcc.storefronts.countries.{$storefront}" => $entry + ['path' => strtolower($storefront) . '-shop', 'currency' => 'SAR', 'active' => true]]);
    }
}
