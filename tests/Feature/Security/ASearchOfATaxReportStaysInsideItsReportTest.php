<?php

namespace Tests\Feature\Security;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/**
 * What is typed in the search box of a tax report narrows the report and never widens it.
 *
 * The words are looked for in more than one place, and the alternatives stand inside brackets of their own, so the shop, the status and the period of the
 * report go on holding for each of them.
 */
class ASearchOfATaxReportStaysInsideItsReportTest extends TestCase
{
    use BuildsTaxReportWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxReportWorld();
        if (!Schema::hasColumn('shops', 'contact')) {
            // The telephone number of a shop, which its form writes and the list of every vendor searches.
            Schema::table('shops', static fn (Blueprint $table) => $table->string('contact')->nullable());
        }
        $this->sellInRiyals();
    }

    /** Every order of the vendor's shop answers these words, and so do orders of the other two shops. */
    #[DataProvider('wordsThatEveryShopAnswers')]
    public function test_a_vendor_finds_the_orders_of_their_own_shop_alone(string $words): void
    {
        $own = $this->amountsOn($this->asTheVendor('get-vat-report')->assertOk());

        $this->assertNotEmpty($own);
        $this->assertSame($own, $this->amountsOn($this->asTheVendor('get-vat-report?search=' . $words)->assertOk()));
    }

    #[DataProvider('wordsThatEveryShopAnswers')]
    public function test_the_administrator_finds_the_orders_of_the_shop_that_is_open_alone(string $words): void
    {
        $this->assertSame(
            $this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7')->assertOk()),
            $this->amountsOn($this->asTheAdmin('vendor-tax-report?shop_id=7&search=' . $words)->assertOk()),
        );
    }

    /** @return array<string, array{0: string}> */
    public static function wordsThatEveryShopAnswers(): array
    {
        return ['part of an order number' => ['10'], 'the name of a tax' => ['VAT']];
    }

    /** Money that is still held for a vendor is in none of these reports, and searching for it does not put it there. */
    #[DataProvider('theReportsWithASearchBox')]
    public function test_a_sale_that_is_not_settled_is_not_found(string $viewer, string $uri): void
    {
        DB::table('order_transactions')->where('order_id', '!=', 101)->delete();
        $open = fn (): array => array_filter($this->amountsOn($this->{$viewer}($uri)->assertOk()), static fn (string $amount): bool => preg_match('/[1-9]/', $amount) === 1);
        $this->assertNotEmpty($open(), 'the search finds the sale while it is settled');

        DB::table('order_transactions')->update(['status' => 'hold']);

        $this->assertSame([], $open());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function theReportsWithASearchBox(): array
    {
        return [
            'the vendor, on his own panel' => ['asTheVendor', 'get-vat-report?search=VAT'],
            'one vendor' => ['asTheAdmin', 'vendor-tax-report?shop_id=7&search=VAT'],
            'every vendor' => ['asTheAdmin', 'vendor-wise-taxes?search=VAT'],
            'the orders behind the commissions of the platform' => ['asTheAdmin', 'get-tax-details?source=admin_commission&search=VAT&' . self::EVERY_SOURCE],
        ];
    }

    /** The report of an account that has no shop is empty. */
    public function test_a_vendor_who_has_no_shop_is_shown_no_sale(): void
    {
        DB::table('shops')->where('seller_id', self::VENDOR)->delete();

        $this->assertSame(0, $this->asTheVendorsApp()->assertOk()->json('total_orders'));
    }
}
