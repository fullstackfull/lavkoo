<?php

namespace Tests\Feature\Pos;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A cashier's search box finds the goods of the shop whose till it is, and draws them in that panel's own list.
 *
 * This is the characterization of the last product read the two tills held a copy of each --
 * `POSController::getSearchedProductsView`, twenty-one lines twice -- written and run green BEFORE those copies became one, so it is
 * evidence that nothing a cashier sees moved rather than a description of whatever the new code does.
 *
 * The two copies differed in three things, and the statements below pin each:
 *
 *   1. WHOSE goods. The admin copy filtered `added_by => 'in_house'`, the vendor copy
 *      `added_by => 'seller', seller_id => auth('seller')->id()`, which is {@see \App\Services\Pos\TillProductScope::of()} exactly.
 *   2. The vendor copy also filtered `status => 1`, which is REDUNDANT: both pass `scope: 'active'`, and
 *      `Product::scopeActive()` already does `->where(['status' => 1])`. `test_a_till_does_not_find_its_own_inactive_product`
 *      is that redundancy measured at both panels rather than asserted in prose.
 *   3. The partial. `admin-views.pos.partials._search-product` against `POS::SEARCH[VIEW]`, which is the same file under
 *      `vendor-views`, and the two are genuinely different markup -- the vendor wraps the rows in a `list-group`, the admin prints
 *      an SKU line and the product's country tag. `.claude/rules/auction-ui.md` forbids copying markup between the two trees, so
 *      both stay and the panel chooses, which is what {@see \App\Services\Pos\TillViews::of()} is for.
 *
 * The vendor copy ALSO eager-loaded `clearanceSale` with its `active()` scope where the admin copy loaded no relation. Neither
 * partial prints a price, a discount or a clearance sale (they print the image, name, category, brand, shop and, at the admin's,
 * the SKU), so that eager load answered nothing: it is a query and not a figure, and it goes with the collapse. The QUICK VIEW's
 * clearance eager-load is read by its own partial and stays where it is.
 *
 * WHY THIS FILE REGISTERS A DATABASE FUNCTION. The search's ordering clause is
 * `orderByRaw("CASE WHEN name LIKE ? THEN 1 ELSE 2 END, LOCATE(?, name), name")` -- `LOCATE` is MySQL's and MariaDB's, and the
 * harness engine has no such function, so the route answers 500 here and not because of anything this code does
 * (`SQLSTATE[HY000]: General error: 1 no such function: LOCATE`, measured). The helper below gives SQLite the same function, by
 * its definition: the 1-based position of the needle, or 0. Nothing else is shimmed, and the clause is left exactly as production
 * sends it.
 */
final class TheTwoTillsSearchTheirOwnShelfAlikeTest extends PosTillTestCase
{
    private const IN_HOUSE = 921;

    private const THE_SELLERS = 922;

    /** @return array<string, array{0: string, 1: int, 2: int}> */
    public static function theTwoTills(): array
    {
        return [
            'the admin till' => [self::ADMIN_TILL, self::IN_HOUSE, self::THE_SELLERS],
            'the vendor till' => [self::VENDOR_TILL, self::THE_SELLERS, self::IN_HOUSE],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->giveSqliteTheServersLocate();

        $this->shelfProduct(id: self::IN_HOUSE, stock: 5, till: self::ADMIN_TILL);
        $this->shelfProduct(id: self::THE_SELLERS, stock: 5, till: self::VENDOR_TILL);
    }

    /**
     * `LOCATE(needle, haystack)` as the server defines it: the 1-based position of the needle, or 0 when it is not there.
     *
     * Registered on the harness connection only. Without it every search answers 500 on SQLite, whatever the controller does.
     */
    private function giveSqliteTheServersLocate(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'sqlite') {
            return;
        }

        $connection->getPdo()->sqliteCreateFunction(
            'LOCATE',
            static function (?string $needle, ?string $haystack): int {
                if ($needle === null || $haystack === null) {
                    return 0;
                }

                $at = strpos($haystack, $needle);

                return $at === false ? 0 : $at + 1;
            },
            2,
        );
    }

    /** @return array<string, mixed> */
    private function searchAtTill(string $till, string $keywords): array
    {
        $url = ($till === self::ADMIN_TILL ? '/admin' : '/vendor') . '/pos/search-product?name=' . urlencode($keywords);

        $response = $this->actingAtTill($till)->get($url);
        $response->assertOk();

        return $response->json();
    }

    #[DataProvider('theTwoTills')]
    public function test_a_till_finds_its_own_shops_product(string $till, int $ownProduct): void
    {
        $answer = $this->searchAtTill($till, 'Product ' . $ownProduct);

        $this->assertSame(1, $answer['count']);
        $this->assertSame($ownProduct, $answer['id'], 'the screen pre-selects the first hit by id');
        $this->assertStringContainsString('data-id="' . $ownProduct . '"', $answer['result']);
        $this->assertStringContainsString('Product ' . $ownProduct, $answer['result']);
    }

    #[DataProvider('theTwoTills')]
    public function test_a_till_does_not_find_the_other_shops_product(string $till, int $ownProduct, int $theOthers): void
    {
        $answer = $this->searchAtTill($till, 'Product ' . $theOthers);

        $this->assertSame(0, $answer['count']);
        $this->assertArrayNotHasKey('id', $answer, 'nothing is pre-selected when the till may sell none of what was searched for');
        $this->assertStringNotContainsString('data-id="' . $theOthers . '"', $answer['result']);
    }

    #[DataProvider('theTwoTills')]
    public function test_a_till_does_not_find_its_own_inactive_product(string $till, int $ownProduct): void
    {
        DB::table('products')->where('id', $ownProduct)->update(['status' => 0]);

        $answer = $this->searchAtTill($till, 'Product ' . $ownProduct);

        $this->assertSame(0, $answer['count'], 'an unpublished product is not on the counter at either till');
        $this->assertArrayNotHasKey('id', $answer);
    }

    #[DataProvider('theTwoTills')]
    public function test_a_till_finds_its_own_product_by_code_and_by_barcode(string $till, int $ownProduct): void
    {
        DB::table('products')->where('id', $ownProduct)->update(['barcode' => '500' . $ownProduct]);

        $byCode = $this->searchAtTill($till, 'CODE' . $ownProduct);
        $byBarcode = $this->searchAtTill($till, '500' . $ownProduct);

        $this->assertSame(1, $byCode['count'], 'a cashier typing the SKU finds the line');
        $this->assertSame($ownProduct, $byCode['id']);
        $this->assertSame(1, $byBarcode['count'], 'a scanner typing the barcode finds the line');
        $this->assertSame($ownProduct, $byBarcode['id']);
    }

    #[DataProvider('theTwoTills')]
    public function test_a_word_that_matches_nothing_is_answered_as_no_product(string $till): void
    {
        $answer = $this->searchAtTill($till, 'nothing-on-any-shelf');

        $this->assertSame(0, $answer['count']);
        $this->assertArrayNotHasKey('id', $answer);
        $this->assertStringContainsString('No Product Found', $answer['result'], 'the partial says so rather than drawing an empty list');
    }

    /** Each panel draws the result in its OWN markup, which is why the two partials are not one file. */
    #[DataProvider('theTwoTills')]
    public function test_a_till_draws_the_result_in_its_own_list(string $till, int $ownProduct): void
    {
        $answer = $this->searchAtTill($till, 'Product ' . $ownProduct);

        if ($till === self::ADMIN_TILL) {
            $this->assertStringNotContainsString('<li class="select-product-item">', $answer['result']);
            $this->assertStringContainsString('<bdi class="k-found__code">CODE' . $ownProduct . '</bdi>', $answer['result'], "the admin's row carries its code");
            $this->assertMatchesRegularExpression('~<bdi class="k-found__shop">[^<]+</bdi>~', $answer['result'], "and names the shop");
            $this->assertStringContainsString('data-code="CODE' . $ownProduct . '"', $answer['result'], 'a scanned code is compared with the code of the row');

            return;
        }

        $this->assertStringContainsString('<ul class="list-group list-unstyled gap-3">', $answer['result'], "the vendor's rows sit in a list-group");
        $this->assertStringContainsString('<li class="select-product-item">', $answer['result']);
        $this->assertStringContainsString('Brand Name: ', $answer['result'], "the vendor's row carries its own brand label");
        $this->assertStringNotContainsString('SKU : ', $answer['result'], "and no SKU line, which only the admin's row has");
    }
}
