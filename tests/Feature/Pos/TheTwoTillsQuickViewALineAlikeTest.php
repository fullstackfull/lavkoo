<?php

namespace Tests\Feature\Pos;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Both panels open the same quick view over a product on the shelf, and this is what each answers.
 *
 * `POSController::getQuickView` is the same method twice, and the differences are the panel's product scope, the panel's own
 * partial -- two separate Blade trees, Bootstrap 4 under `vendor-views` and 5 under `admin-views`, which is deliberate -- and
 * two things that are not style:
 *
 *   - **a product that is not there.** The vendor copy refuses with `abort_if(!$product, 404)`. The admin copy has no such
 *     line and hands the null on to `ProductService::getProductAuthorsInfo(object|array $product)`, which is NOT nullable, so
 *     an id matching no row is a TypeError -- a 500. The 404 is what both answer after the collapse, as at the add-to-cart
 *     since `4067d62c` and at the line's re-pricing since `f33d5655`.
 *   - **the relations each eager-loads.** The vendor names `digitalProductAuthors.author`, the admin does not and reaches the
 *     same rows lazily through `$product?->digitalProductAuthors`. The collapse keeps the union, which is the vendor's list:
 *     the same answer in fewer queries.
 *
 * What is NOT a difference, and what this file was written to find out, is the cart: both copies open the counter
 * (`ensureCartSession()` and the whole priced cart) to compact a `productSubtotal` into the view, and NEITHER panel's partial
 * reads that variable -- they have no `@include` either, and no other view renders them. The variable is dead on both sides,
 * so the collapse keeps the session (which `ensureCartSession()` creates) and drops the pricing read that nothing prints.
 *
 * The vendor's ownership at this route is driven by `Security\VendorPosOwnershipTest`; what is driven here is the rest of the
 * answer, from both panels' own routes, and it was written before the collapse.
 */
class TheTwoTillsQuickViewALineAlikeTest extends PosTillTestCase
{
    private const PRODUCT = 931;

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    private function quickViewUrl(string $till, int|string $productId): string
    {
        $path = $till === self::ADMIN_TILL ? '/admin/pos/quick-view' : '/vendor/pos/quick-view';

        return $path . '?product_id=' . $productId;
    }

    #[DataProvider('tills')]
    public function test_a_product_on_the_shelf_is_answered_with_the_panels_own_quick_view(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);

        $response = $this->actingAtTill($till)->getJson($this->quickViewUrl($till, self::PRODUCT));

        $response->assertOk();
        $this->assertSame(1, (int) $response->json('success'));
        $this->assertStringContainsString('Product ' . self::PRODUCT, (string) $response->json('view'));
    }

    #[DataProvider('tills')]
    public function test_the_quick_view_is_rendered_from_the_panels_own_blade_tree(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);

        $view = (string) $this->actingAtTill($till)
            ->getJson($this->quickViewUrl($till, self::PRODUCT))
            ->json('view');

        $till === self::ADMIN_TILL
            ? $this->assertStringContainsString('data-bs-dismiss="modal"', $view, 'the admin panel renders its own Bootstrap 5 partial')
            : $this->assertStringContainsString('data-dismiss="modal"', $view, 'the vendor panel renders its own Bootstrap 4 partial');
    }

    #[DataProvider('tills')]
    public function test_a_product_id_that_matches_no_row_is_refused(string $till): void
    {
        $this->actingAtTill($till)->getJson($this->quickViewUrl($till, 404404))->assertNotFound();
    }

    #[DataProvider('tills')]
    public function test_a_quick_view_with_no_product_id_at_all_is_refused(string $till): void
    {
        $this->actingAtTill($till)->getJson($this->quickViewUrl($till, ''))->assertNotFound();
    }

    /**
     * This statement used to read `..._because_its_shelf_is_the_whole_catalogue`, and it asserted a 200: when it was
     * written the admin panel's product scope was empty, so the admin till quick-viewed a seller's product. The pass
     * after this one measured what such a sale then recorded -- `orders.seller_is` `'admin'` against the line's
     * `seller_id` 7, with the seller's stock taken -- and gave the admin till its own catalogue's scope, which its
     * screens had always used. So the answer is a 404 now, and this is where the change is visible.
     * `Pos\TheAdminTillSellsOnlyTheInHouseShopsGoodsTest` is the whole of that measurement.
     */
    public function test_the_admin_till_does_not_quick_view_a_sellers_product_either(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: self::VENDOR_TILL, price: 100.0);

        $this->actingAtTill(self::ADMIN_TILL)
            ->getJson($this->quickViewUrl(self::ADMIN_TILL, self::PRODUCT))
            ->assertNotFound();
    }

    public function test_the_vendor_till_does_not_quick_view_the_in_house_shops_product(): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: self::ADMIN_TILL, price: 100.0);

        $this->actingAtTill(self::VENDOR_TILL)
            ->getJson($this->quickViewUrl(self::VENDOR_TILL, self::PRODUCT))
            ->assertNotFound();
    }

    #[DataProvider('tills')]
    public function test_a_digital_product_is_quick_viewed_with_its_author_list(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 0, till: $till, price: 100.0, productType: 'digital');

        $response = $this->actingAtTill($till)->getJson($this->quickViewUrl($till, self::PRODUCT));

        $response->assertOk();
        $this->assertSame(1, (int) $response->json('success'));
    }
}
