<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\POS\CartController as AdminTill;
use App\Http\Controllers\Admin\POS\POSOrderController as AdminOrderWriter;
use App\Http\Controllers\Vendor\POS\CartController as VendorTill;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorOrderWriter;
use App\Models\Order;
use App\Models\User;
use App\Utils\CartManager;
use App\Services\Storefront\StorefrontTax;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsPosSaleWorld;
use Tests\Support\KeepsTranslateOffLanguageFiles;

/**
 * The till screen on an installation that has not published the tax add-on, which is the state this application ships in.
 *
 * `getTaxModuleSystemTypesConfig()` answers `['SystemTaxVat' => null, ...]` whenever `getCheckAddonPublishedStatus('TaxModule')` is false —
 * the module is absent, or `modules_statuses.json` says it is off, or its `Addon/info.php` is not published. Three views then read
 * `$systemTaxConfig['SystemTaxVat']['is_active']` with nothing between them and that null: both panels' POS cart partials and the admin POS
 * receipt. PHP raises a warning for the offset read, Laravel's `HandleExceptions` turns every warning into an `ErrorException`, and the
 * screen is a 500 — the whole till, not the tax row. The vendor POS receipt is the one of the four that already guards it with `?? false`,
 * which is why that surface works and is the shape the other three now take.
 *
 * Both halves are driven, because a guard that always reads false would pass the first and silently delete the tax row from every
 * installation that does charge tax: each surface is rendered once with the module unpublished, where it must come back whole and WITHOUT a
 * tax row, and once with an active order-wise setup, where the tax row must be there with its figure.
 *
 * The screens are rendered through the controller actions a cashier's browser calls rather than by rendering the partial with hand-made
 * data, because the defect is in what the view does with what the application gives it.
 */
final class TheTillScreenSurvivesAnUnpublishedTaxModuleTest extends ApiAddressTestCase
{
    use BuildsPosSaleWorld;
    use KeepsTranslateOffLanguageFiles;

    private const SELLER_ID = 5;


    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->buildPosSaleWorld(sellerId: self::SELLER_ID);
        $this->keepTranslateOffLanguageFiles();
        $this->thePlatformHasOneCurrency();
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();

        parent::tearDown();
    }

    /** Enough of a money world for a figure to be printable at all; none of it is what is under test. */
    private function thePlatformHasOneCurrency(): void
    {
        DB::table('currencies')->updateOrInsert(['code' => 'SAR'], ['name' => 'Saudi Riyal', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        cache()->forget('active_currency_list');

        foreach ([
            'currency_model' => 'multi_currency',
            'system_default_currency' => (string) DB::table('currencies')->where('code', 'SAR')->value('id'),
            'decimal_point_settings' => '2',
            'currency_symbol_position' => 'right',
        ] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }

        clearWebConfigCacheKeys();
    }

    /**
     * The tax configuration the application hands its views, written where the helper reads it.
     *
     * `getTaxModuleSystemTypesConfig()` memoises its answer under `StorefrontTax::cacheKey()`, so putting the answer there is the same state
     * the helper would reach — and the only one reachable without an unpublished module on disk.
     */
    private function theTaxModuleIs(?array $setup): void
    {
        Cache::put(app(StorefrontTax::class)->cacheKey(payer: 'vendor', withVat: true), [
            'SystemTaxVat' => $setup,
            'SystemTaxVatType' => 'order_wise',
            'is_included' => 0,
            'productWiseTax' => false,
            'categoryWiseTax' => false,
            'taxVats' => [],
        ], 3600);
    }

    /** What the helper answers when the add-on is not published: no setup at all. */
    private function theTaxModuleIsNotPublished(): void
    {
        $this->theTaxModuleIs(null);
    }

    /** An order-wise setup that is switched on and charges on top, so the row the guard decides about is drawn. */
    private function theTaxModuleChargesTaxOnTop(): void
    {
        $this->theTaxModuleIs(['id' => 1, 'tax_type' => 'order_wise', 'is_active' => 1, 'is_included' => 0, 'tax_ids' => [], 'additionalData' => []]);
    }

    /** The same setup with a rate behind it, for the two cases that ask what the arithmetic answers rather than what a screen draws. */
    private function aFifteenPerCentOrderWiseSetup(): array
    {
        return [
            'SystemTaxVat' => ['id' => 1, 'tax_type' => 'order_wise', 'is_active' => 1, 'is_included' => 0, 'tax_ids' => [1], 'additionalData' => []],
            'SystemTaxVatType' => 'order_wise',
            'is_included' => 0,
            'productWiseTax' => false,
            'categoryWiseTax' => false,
            'taxVats' => [['id' => 1, 'name' => 'VAT', 'tax_rate' => 15]],
        ];
    }

    /** The same shape with no setup at all, which is what the helper answers for an unpublished add-on. */
    private function noTaxSetupAtAll(): array
    {
        return ['SystemTaxVat' => null] + $this->aFifteenPerCentOrderWiseSetup();
    }

    /** @return array<string, array{0: class-string}> */
    public static function tills(): array
    {
        return ['the admin till' => [AdminTill::class], 'the vendor till' => [VendorTill::class]];
    }

    /** @return array<string, array{0: class-string, 1: string}> */
    public static function receipts(): array
    {
        return [
            'the admin till' => [AdminOrderWriter::class, 'admin-views.pos.order.invoice'],
            'the vendor till' => [VendorOrderWriter::class, 'vendor-views.pos.order.invoice'],
        ];
    }

    /**
     * The shelf the panel under test sells from.
     *
     * `TillProductScope` asks `added_by` of every product a till reads, so the one line these fixtures session is only on the counter of
     * the shop that owns it: the shared world builds product 1 as seller 5's, which the admin till may not sell. Each data set is driven
     * against its own panel's goods, because what is under test here is the tax row, not whose product it is.
     *
     * @param class-string $panel
     */
    private function giveProductOneTo(string $panel): void
    {
        $theAdmins = in_array($panel, [AdminTill::class, AdminOrderWriter::class], true);

        DB::table('products')->where('id', 1)->update(
            $theAdmins ? ['added_by' => 'admin', 'user_id' => 0] : ['added_by' => 'seller', 'user_id' => self::SELLER_ID],
        );
    }

    /** @param class-string $controller */
    private function theCartScreenOf(string $controller): string
    {
        $this->giveProductOneTo(panel: $controller);

        $cartId = 'saved-customer-' . $this->customer->id;
        session([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => [[
                'id' => 1, 'customerId' => $this->customer->id, 'customerOnHold' => false, 'quantity' => 2, 'price' => 30,
                'name' => 'Product 1', 'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
            ], now()],
        ]);

        $answer = app($controller)->updateQuantity(Request::create('/pos/update-quantity', 'POST', ['quantity' => 0]));

        return (string) ($answer->getData(true)['view'] ?? '');
    }

    /** @param class-string $writer */
    private function aCounterSaleOf(string $writer): Order
    {
        $this->giveProductOneTo(panel: $writer);

        $cartId = 'saved-customer-' . $this->customer->id;
        session([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => [[
                'id' => 1, 'customerId' => $this->customer->id, 'customerOnHold' => false, 'quantity' => 2, 'price' => 30,
                'name' => 'Product 1', 'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
            ], now()],
        ]);

        app($writer)->placeOrder(Request::create('/pos/place-order', 'POST', ['amount' => 60, 'type' => 'wallet', 'fulfillment' => 'instant']));

        $order = Order::with(['customer', 'details.product'])->orderByDesc('id')->first();

        $this->assertNotNull($order, 'the counter sale did not go through, so there is no receipt to print');

        return $order;
    }

    #[DataProvider('tills')]
    public function test_the_till_cart_is_served_when_the_tax_module_is_not_published(string $controller): void
    {
        $this->theTaxModuleIsNotPublished();

        $screen = $this->theCartScreenOf($controller);

        $this->assertStringContainsString('60.00SAR', $screen, 'the cart screen did not come back with its figures');
        $this->assertStringNotContainsString('VAT/TAX', $screen, 'a tax row was drawn for an installation with no tax module');
    }

    #[DataProvider('tills')]
    public function test_the_till_cart_still_draws_its_tax_row_when_tax_is_charged_on_top(string $controller): void
    {
        $this->theTaxModuleChargesTaxOnTop();

        $screen = $this->theCartScreenOf($controller);

        $this->assertStringContainsString('VAT/TAX', $screen, 'the guard hid the tax row from an installation that does charge tax');
    }

    /** @param class-string $writer */
    #[DataProvider('receipts')]
    public function test_the_receipt_is_printed_when_the_tax_module_is_not_published(string $writer, string $receipt): void
    {
        $this->theTaxModuleIsNotPublished();

        $order = $this->aCounterSaleOf($writer);
        $printed = view($receipt, ['order' => $order])->render();

        $this->assertStringContainsString('60.00SAR', $printed, 'the receipt did not come back with its figures');
        $this->assertStringNotContainsString('VAT', $printed, 'a tax row was printed for an installation with no tax module');
    }

    /** @param class-string $writer */
    #[DataProvider('receipts')]
    public function test_the_receipt_still_prints_its_tax_row_when_tax_is_charged_on_top(string $writer, string $receipt): void
    {
        $this->theTaxModuleChargesTaxOnTop();

        $printed = view($receipt, ['order' => $this->aCounterSaleOf($writer)])->render();

        $this->assertStringContainsString('VAT', $printed, 'the guard hid the tax row from a receipt that does charge tax');
    }

    /**
     * What the guard answers, asked of the arithmetic rather than of a screen.
     *
     * The render cases above can only show that a row is drawn or not drawn. A guard that answered "no setup" for every configuration would
     * pass all of them while quietly charging nothing on every installation that does charge tax, so the rates are asked about directly:
     * fifteen per cent of sixty is nine, and no setup is nought rather than a fatal.
     */
    public function test_an_active_setup_still_charges_its_rate(): void
    {
        $this->assertSame(
            9.0,
            (float) CartManager::getAppliedTaxAmount(product: null, taxConfig: $this->aFifteenPerCentOrderWiseSetup(), totalDiscountedPrice: 60),
            'the guard swallowed the tax of an installation that does charge it',
        );
        $this->assertNotSame([], CartManager::getAppliedTaxIds(product: null, taxConfig: $this->aFifteenPerCentOrderWiseSetup()));
    }

    public function test_no_setup_at_all_charges_nothing_instead_of_raising(): void
    {
        $this->assertSame(
            0,
            CartManager::getAppliedTaxAmount(product: null, taxConfig: $this->noTaxSetupAtAll(), totalDiscountedPrice: 60),
            'an installation with no tax module was charged tax',
        );
        $this->assertSame([], CartManager::getAppliedTaxIds(product: null, taxConfig: $this->noTaxSetupAtAll()));
        $this->assertSame(0, CartManager::getAppliedShippingTaxAmount(taxConfig: $this->noTaxSetupAtAll(), totalShippingCost: 10, totalDiscountedPrice: 60, applicableShippingAmount: 60));
        $this->assertSame([], CartManager::getAppliedShippingTaxIds(taxConfig: $this->noTaxSetupAtAll()));
    }
}
