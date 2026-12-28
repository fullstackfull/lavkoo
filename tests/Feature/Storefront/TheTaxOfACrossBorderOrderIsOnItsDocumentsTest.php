<?php

namespace Tests\Feature\Storefront;

use App\Services\Shipping\OrderCustomsQuote;
use App\Services\Shipping\OrderTaxQuote;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\OffersOneGateway;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;

/**
 * h:189: the tax a customer was shown before paying for an order that crosses a border is on every document of that order, in the words that were kept, and on none of
 * an order that kept none. Each page is the one its real route draws.
 */
class TheTaxOfACrossBorderOrderIsOnItsDocumentsTest extends ApiAddressTestCase
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use OffersOneGateway;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const SELLER = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildOrderCurrencySurfaceWorld();
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
        (require database_path('migrations/2026_12_20_100400_add_customs_quote_to_orders_table.php'))->up();
        // The order page of the customer asks for the reviews of the order and for the ways of paying, which no other document does.
        $this->offerOneGateway();
        foreach (['cash_on_delivery', 'digital_payment', 'offline_payment'] as $method) {
            $this->setSetting($method, '{"status":"1"}');
        }
        Schema::table('reviews', static function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
        });
        OrderCustomsQuote::forget();
    }

    protected function tearDown(): void
    {
        OrderCustomsQuote::forget();

        parent::tearDown();
    }

    public function test_every_document_of_the_order_names_the_tax_that_was_kept(): void
    {
        $tax = new OrderTaxQuote(country: 'SA', company: 'Lavkoo Saudi Company', included: true, rates: [['name' => 'VAT', 'rate' => 15.0]], confirmed: false, route: 'SA:KW');

        foreach ($this->theDocumentsOfAnOrderKeeping(['tax' => $tax->toArray()]) as $document => $html) {
            $words = $this->theRowOf($html);
            $this->assertStringContainsString('VAT 15% ' . translate('this_tax_is_included_in_the_prices'), (string) $words, $document);
            $this->assertStringContainsString('Saudi Arabia (Lavkoo Saudi Company)', (string) $words, $document);
            $this->assertStringContainsString(translate('the_tax_of_a_delivery_to_this_country_has_not_been_confirmed'), (string) $words, $document);
        }
    }

    public function test_an_order_that_kept_no_tax_gains_no_row(): void
    {
        foreach ($this->theDocumentsOfAnOrderKeeping(null) as $document => $html) {
            $this->assertNotSame('', $html, $document);
            $this->assertNull($this->theRowOf($html), $document);
        }
    }

    /**
     * @param array<string, mixed>|null $kept
     * @return array<string, string> the page of each document
     */
    private function theDocumentsOfAnOrderKeeping(?array $kept): array
    {
        $order = $this->placeOrderFrom(country: 'SA', productId: 1);
        DB::table('orders')->where('id', $order->id)->update(['customs_quote' => $kept === null ? null : json_encode($kept)]);
        $page = fn (string $view, string $route): string => $this->captureRender($view, fn () => $this->get(route($route, ['id' => $order->id])));

        $this->asTheCustomerOnTheWebsite($order->customer->forceFill(['is_active' => 1]));
        $pages = [
            'the invoice of the customer' => $page(VIEW_FILE_NAMES['order_invoice'], 'generate-invoice'),
            'the order in the account of the customer' => $page(VIEW_FILE_NAMES['account_order_details'], 'account-order-details'),
        ];
        $this->openTheAdminPanel();
        $pages += [
            'the invoice of the panel' => $page('admin-views.order.invoice', 'admin.orders.generate-invoice'),
            'the order in the panel' => $page('admin-views.order.order-details', 'admin.orders.details'),
        ];
        $this->sellTheOrderToTheVendor(order: $order, vendorId: self::SELLER);
        $this->openTheVendorPanel(vendorId: self::SELLER);

        return $pages + [
            'the invoice of the seller' => $page('vendor-views.order.invoice', 'vendor.orders.generate-invoice'),
            'the order at the seller' => $page('vendor-views.order.order-details', 'vendor.orders.details'),
        ];
    }

    private function theRowOf(string $html): ?string
    {
        return preg_match('/<(tr|div)(?: class="[^"]*")? data-kept-tax>(.*?)<\/\1>/s', $html, $found) === 1 ? trim((string) preg_replace('/\s+/', ' ', strip_tags($found[2]))) : null;
    }
}
