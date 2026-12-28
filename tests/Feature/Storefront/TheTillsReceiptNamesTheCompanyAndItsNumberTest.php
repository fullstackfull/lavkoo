<?php

namespace Tests\Feature\Storefront;

use App\Enums\SessionKey;
use App\Http\Controllers\Admin\POS\POSOrderController as AdminOrderWriter;
use App\Http\Controllers\RestAPI\v3\seller\POSController as SellerAppTill;
use App\Http\Controllers\Vendor\POS\POSOrderController as VendorOrderWriter;
use App\Models\Admin;
use App\Models\LegalEntity;
use App\Models\Order;
use App\Models\Seller;
use App\Models\User;
use App\Services\Storefront\InvoiceNumberAllocator;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\OrderLegalEntitySnapshot;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\ActivatesStorefront;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsPosSaleWorld;
use Tests\Support\KeepsTranslateOffLanguageFiles;

/**
 * Who sold a counter sale, and under which number, on the paper the customer walks away with (GCC-13, D1-03; d:77).
 *
 * The invoice the panels print of an order named the company and carried its number, and the receipt of the very same order named a shop and the order id. It is
 * the one copy most counter customers ever hold, so it says the same two things now: the company's lines come from the reader the invoices use, and the number
 * from the allocator they use, which is why a receipt printed before the invoice and one printed after it carry the same number.
 *
 * Each sale here goes through the real `placeOrder`, and it is the sale that records its company. Nothing is asked of the market: a sale that records no company
 * prints the receipt it always printed, in Kuwait as in Saudi Arabia.
 */
final class TheTillsReceiptNamesTheCompanyAndItsNumberTest extends ApiAddressTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;
    use BuildsPosSaleWorld;
    use KeepsTranslateOffLanguageFiles;

    private const SELLER_ID = 5;

    private const NUMBERS = 'legal_entity_invoice_numbers';

    private const PLATFORM_ADDRESS = 'Olaya Street, Riyadh';

    private const SHOP = ['name' => 'The counter shop', 'address' => 'Shop street 5', 'image_full_url' => null];

    /** What two of product 1 at 30 apiece read as on the receipt of each market: the stored 60 in the platform's money, and the same 60 in dinars. */
    private const THE_LINE_READS = ['SA' => '225.00SAR', 'KW' => '60.000KD'];

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->buildPosSaleWorld(sellerId: self::SELLER_ID);
        $this->keepTranslateOffLanguageFiles();
        $this->anOrderCanRecordItsMarketItsCompanyAndItsNumber();
        $this->thePlatformsOwnSettings();
        $this->bothMarketsAreServed();
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();

        parent::tearDown();
    }

    private function anOrderCanRecordItsMarketItsCompanyAndItsNumber(): void
    {
        if (!Schema::hasColumn('products', StorefrontCatalog::COLUMN)) {
            Schema::table('products', fn ($table) => $table->string(StorefrontCatalog::COLUMN, 2)->nullable());
        }
        foreach ([
            '2026_11_26_100000_add_storefront_snapshot_to_orders_table',
            '2026_11_27_100000_create_legal_entities_table',
            '2026_11_27_100100_add_legal_entity_to_orders_table',
            '2027_02_02_100000_create_legal_entity_invoice_numbers_table',
            '2027_03_22_100000_say_from_which_day_a_company_numbers_its_invoices',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        foreach ([OrderStorefrontSnapshot::class, OrderLegalEntitySnapshot::class, LegalEntityRegistry::class, InvoiceNumberAllocator::class] as $remembers) {
            app()->forgetInstance($remembers);
        }
    }

    private function thePlatformsOwnSettings(): void
    {
        foreach (['USD' => ['$', 1], 'SAR' => ['SAR', 3.75], 'KWD' => ['KD', 0.307]] as $code => [$symbol, $rate]) {
            DB::table('currencies')->updateOrInsert(['code' => $code], ['name' => $code, 'symbol' => $symbol, 'exchange_rate' => $rate, 'status' => 1]);
        }
        cache()->forget('active_currency_list');

        foreach ([
            'currency_model' => 'multi_currency',
            'system_default_currency' => (string) DB::table('currencies')->where('code', 'SAR')->value('id'),
            'decimal_point_settings' => '2',
            'currency_symbol_position' => 'right',
            'company_name' => 'Lavkoo',
            'shop_address' => self::PLATFORM_ADDRESS,
        ] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        clearWebConfigCacheKeys();
    }

    private function bothMarketsAreServed(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.legal.grandfathered' => ['SA', 'KW'],
        ]);
        $this->approveNoTaxFor('KW');
        $this->activateStorefrontFor('KW');
        StorefrontCatalog::flush();
    }

    private function eachMarketHasItsCompany(): void
    {
        config(['gcc.storefronts.legal_entities.enabled' => true]);

        foreach (['SA', 'KW'] as $country) {
            LegalEntity::query()->create([
                'country' => $country,
                'legal_name' => "Company of {$country}",
                'address' => "Head office of {$country}",
                'tax_registration_number' => "TAX-{$country}",
                'commercial_registration_number' => "CR-{$country}",
                'invoice_series_key' => "INV-{$country}",
                'invoices_numbered_from' => '2020-01-01',
                'status' => true,
            ]);
        }
        app(LegalEntityRegistry::class)->flush();
    }

    private function theSeriesIsOn(): void
    {
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => '{series}/{number:4}']);
    }

    /** @param class-string $writer */
    private function aCartIsHeldAtTheCounterOf(string $writer, string $country): void
    {
        DB::table('products')->update([StorefrontCatalog::COLUMN => $country]);
        $this->theCountersGoodsBelongToTheShopOf($writer);
        $cartId = 'saved-customer-' . $this->customer->id;
        session([
            SessionKey::CURRENT_USER => $cartId,
            SessionKey::CART_NAME => [$cartId],
            $cartId => [
                [
                    'id' => 1, 'customerId' => $this->customer->id, 'customerOnHold' => true, 'quantity' => 2, 'price' => 30, 'name' => 'Product 1',
                    'productType' => 'physical', 'image' => null, 'discount' => 0, 'variant' => '', 'variations' => [],
                ],
                now(),
            ],
        ]);
    }

    /** @param class-string $writer */
    private function aCounterSaleOf(string $writer, string $country): Order
    {
        $this->aCartIsHeldAtTheCounterOf(writer: $writer, country: $country);

        app($writer)->placeOrder(Request::create('/pos/place-order', 'POST', ['amount' => 60, 'type' => 'card', 'fulfillment' => 'instant']));

        return Order::with(['customer', 'details.product'])->orderByDesc('id')->firstOrFail();
    }

    private function theReceiptOf(Order $order, string $panel): string
    {
        return view("{$panel}.pos.order.invoice", ['order' => $order, 'shop' => (object) self::SHOP])->render();
    }

    /** What a person reads on the receipt above the goods: the shop, who sold it, and the sale's own numbers. */
    private function readAboveTheGoods(string $receipt): string
    {
        return self::theWordsOf(preg_split('/text-nowrap|<ol>/', $receipt)[0]);
    }

    /** The words of a page in their order. How a label is set off from its value, by a colon or by a column of its own, is the drawing of each receipt. */
    private static function theWordsOf(string $html): string
    {
        return trim(preg_replace('/[\s:]+/', ' ', strip_tags(str_replace(['<dd', '</dd>', "\u{00A0}"], [' <dd', '</dd> ', ''], $html))));
    }

    /** @return array<string, array{0: class-string, 1: string, 2: string, 3: string}> the till, its panel, the market, and the address its receipt opens with */
    public static function counterSales(): array
    {
        $sales = [];

        foreach (['SA', 'KW'] as $country) {
            $sales["the platform's till in {$country}"] = [AdminOrderWriter::class, 'admin-views', $country, 'Lavkoo'];
            $sales["a seller's till in {$country}"] = [VendorOrderWriter::class, 'vendor-views', $country, 'The counter shop Shop street 5'];
        }

        return $sales;
    }

    /**
     * The company takes the place of the platform's address, which is not where it is registered. A seller's own shop keeps its name and street: that is where the
     * customer is standing, and the company is who sold to them.
     *
     * @param class-string $writer
     */
    #[DataProvider('counterSales')]
    public function test_a_receipt_names_the_company_that_sold_and_carries_its_number(string $writer, string $panel, string $country, string $openedWith): void
    {
        $this->eachMarketHasItsCompany();
        $this->theSeriesIsOn();
        $order = $this->aCounterSaleOf(writer: $writer, country: $country);

        $receipt = $this->theReceiptOf(order: $order, panel: $panel);

        $this->assertStringStartsWith(
            "{$openedWith} Company of {$country} Head office of {$country} Tax registration number TAX-{$country} "
            . "Commercial registration number CR-{$country} Order ID {$order->id} Invoice number INV-{$country}/0001 ",
            $this->readAboveTheGoods($receipt),
        );
        $this->assertStringContainsString(self::THE_LINE_READS[$country], $receipt);
    }

    /** The seller app prints its own receipt, out of this answer: the same company and the same number as the paper of the panel. */
    #[DataProvider('markets')]
    public function test_the_seller_app_is_told_the_company_and_the_number_of_a_sale(string $country): void
    {
        $this->eachMarketHasItsCompany();
        $this->theSeriesIsOn();
        $order = $this->aCounterSaleOf(writer: VendorOrderWriter::class, country: $country);

        $answer = $this->whatTheSellerAppIsTold($order);

        $this->assertSame("INV-{$country}/0001", $answer['invoice_number']);
        $this->assertSame([
            ['label' => null, 'value' => "Company of {$country}"],
            ['label' => null, 'value' => "Head office of {$country}"],
            ['label' => 'Tax registration number', 'value' => "TAX-{$country}"],
            ['label' => 'Commercial registration number', 'value' => "CR-{$country}"],
        ], $answer['invoice_issuer']);
        $this->assertSame($answer['invoice_number'], app(InvoiceNumberAllocator::class)->allocate($order), 'the panel prints another number for the same sale');
    }

    /** @return array<string, array{string}> */
    public static function markets(): array
    {
        return ['Saudi Arabia' => ['SA'], 'Kuwait' => ['KW']];
    }

    public function test_the_seller_app_is_told_nothing_new_while_the_switches_are_off(): void
    {
        $order = $this->aCounterSaleOf(writer: VendorOrderWriter::class, country: 'SA');

        $answer = $this->whatTheSellerAppIsTold($order);

        $this->assertSame($order->id, $answer['id']);
        $this->assertArrayNotHasKey('invoice_number', $answer);
        $this->assertArrayNotHasKey('invoice_issuer', $answer);
        $this->assertSame(0, DB::table(self::NUMBERS)->count());
    }

    /** @return array<string, mixed> the answer to the seller whose counter it was: a sale here is written with nobody signed in, so it is given its seller first, and its goods, which are formatted from the catalogue, are left out of the answer */
    private function whatTheSellerAppIsTold(Order $order): array
    {
        $request = Request::create('/api/v3/seller/pos/get-invoice', 'GET', ['id' => $order->id]);
        $request->merge(['seller' => (new Seller())->forceFill(['id' => self::SELLER_ID, 'pos_status' => 1])]);
        DB::table('business_settings')->updateOrInsert(['type' => 'seller_pos'], ['value' => '1']);
        Cache::flush();
        DB::table('orders')->where('id', $order->id)->update(['seller_id' => self::SELLER_ID]);
        DB::table('order_details')->where('order_id', $order->id)->delete();

        return app(SellerAppTill::class)->get_invoice($request)->getData(assoc: true);
    }

    /** The receipt and the invoice are copies of one sale: whichever paper is printed, and however often, the sale has the one number. */
    public function test_a_receipt_printed_again_or_after_the_invoice_carries_the_number_the_sale_has(): void
    {
        $this->eachMarketHasItsCompany();
        $this->theSeriesIsOn();
        $order = $this->aCounterSaleOf(writer: AdminOrderWriter::class, country: 'KW');
        $onTheInvoice = app(InvoiceNumberAllocator::class)->allocate($order);

        foreach (['admin-views', 'vendor-views', 'admin-views'] as $panel) {
            $this->assertStringContainsString("Invoice number {$onTheInvoice} ", $this->readAboveTheGoods($this->theReceiptOf(order: $order, panel: $panel)));
        }
        $this->assertSame(1, DB::table(self::NUMBERS)->count());
    }

    /** The page of a sale lays its receipt out to be read. Reading gives no number: the paper that is printed does. */
    public function test_a_receipt_that_is_only_read_takes_no_number_and_shows_the_one_the_sale_has(): void
    {
        $this->eachMarketHasItsCompany();
        $this->theSeriesIsOn();
        $order = $this->aCounterSaleOf(writer: AdminOrderWriter::class, country: 'KW');
        $read = fn (): string => $this->readAboveTheGoods(view('admin-views.pos.order.invoice', ['order' => $order, 'isOnlyRead' => true])->render());

        $this->assertStringNotContainsString('Invoice number', $read());
        $this->assertSame(0, DB::table(self::NUMBERS)->count());

        $given = app(InvoiceNumberAllocator::class)->allocate($order);
        $this->assertStringContainsString("Invoice number {$given} ", $read());
    }

    /** @param class-string $writer */
    #[DataProvider('counterSales')]
    public function test_a_sale_that_records_no_company_prints_the_receipt_it_always_printed(string $writer, string $panel, string $country): void
    {
        config(['gcc.storefronts.legal_entities.enabled' => true]);
        $this->theSeriesIsOn();
        $order = $this->aCounterSaleOf(writer: $writer, country: $country);

        $this->assertNull($order->entity_snapshot, 'a company was recorded, so this says nothing about a sale without one');
        $this->assertUnchanged(order: $order, panel: $panel);
        $this->assertSame(0, DB::table(self::NUMBERS)->count());
    }

    /**
     * As shipped: the sale records nothing, and one that did (a switch turned on and off again) still prints the receipt of before, with the series table not
     * so much as asked for.
     *
     * @param class-string $writer
     */
    #[DataProvider('counterSales')]
    public function test_a_receipt_is_byte_for_byte_what_it_was_while_the_switches_are_off(string $writer, string $panel, string $country): void
    {
        $this->eachMarketHasItsCompany();
        $order = $this->aCounterSaleOf(writer: $writer, country: $country);
        $this->assertNotNull($order->entity_snapshot);

        config(['gcc.storefronts.legal_entities.enabled' => false, 'gcc.invoice.series.format' => '{series}/{number:4}']);
        Schema::drop(self::NUMBERS);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->assertUnchanged(order: $order, panel: $panel);
        $this->assertSame([], array_filter(
            array_column(DB::getQueryLog(), 'query'),
            static fn (string $query): bool => str_contains($query, self::NUMBERS) || str_contains($query, 'legal_entities'),
        ));
    }

    /** The two places of the receipt this could have moved, as the template printed them before it knew of a company. */
    private function assertUnchanged(Order $order, string $panel): void
    {
        $receipt = $this->theReceiptOf(order: $order, panel: $panel);
        $address = $panel === 'vendor-views' ? self::SHOP['address'] : self::PLATFORM_ADDRESS;

        if ($panel === 'admin-views') {
            $this->assertMatchesRegularExpression('~</h2>\s*<p>' . preg_quote($address, '~') . '</p>\s*</header>~', $receipt);
            $this->assertMatchesRegularExpression('~Order ID</dt><dd class="k-num">' . $order->id . '</dd></div>\s*<div><dt>Date</dt>~', $receipt);

            return;
        }

        $this->assertStringContainsString(
            "</h2>\n        </div>\n        <p class=\"fs-12 mb-0\">\n            {$address}\n        </p>\n    </div>\n    <span class=\"dashed-hr\"></span>\n",
            $receipt,
        );
        $this->assertMatchesRegularExpression(
            '~<td class="text-center text-dark">Order ID : ' . $order->id . '</td>\n            </tr>\n'
                . '            <tr>\n                <td class="text-center text-dark">\s*<span dir="ltr">\d~',
            $receipt,
        );
    }

    /** The print that is handed over the counter: the till draws it on its own page, as soon as the sale is written. */
    #[DataProvider('tills')]
    public function test_the_till_draws_that_receipt_of_the_sale_it_has_just_written(string $writer, string $page): void
    {
        $this->eachMarketHasItsCompany();
        $this->theSeriesIsOn();
        $order = $this->aCounterSaleOf(writer: $writer, country: 'KW');

        $till = $this->theTillOpenedAt($page);

        $this->assertStringContainsString("TAX-KW Commercial registration number CR-KW Order ID {$order->id} Invoice number INV-KW/0001 ", $till);
        $this->assertStringContainsString(self::THE_LINE_READS['KW'], $till);
        $this->assertSame(1, DB::table(self::NUMBERS)->count());
    }

    /** @return array<string, array{0: class-string, 1: string}> the till, and the route of its page */
    public static function tills(): array
    {
        return [
            "the platform's till" => [AdminOrderWriter::class, 'admin.pos.index'],
            "a seller's till" => [VendorOrderWriter::class, 'vendor.pos.index'],
        ];
    }

    /** What a person reads on the till's page, opened by somebody who may open it and with nothing on its shelves. */
    private function theTillOpenedAt(string $page): string
    {
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        Schema::create('brands', static fn (Blueprint $table) => $table->id());
        Schema::create('categories', static function (Blueprint $table): void {
            $table->id();
            $table->integer('position');
        });
        Schema::table('sellers', static fn (Blueprint $table) => $table->boolean('pos_status')->default(0));
        DB::table('sellers')->insert(['id' => self::SELLER_ID, 'pos_status' => 1, 'status' => 'approved']);
        DB::table('business_settings')->updateOrInsert(['type' => 'seller_pos'], ['value' => '1']);
        clearWebConfigCacheKeys();

        $opened = $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1])->setRelation('role', null), 'admin')
            ->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'status' => 'approved']), 'seller')
            ->get(route($page))
            ->assertOk();

        return self::theWordsOf((string) $opened->getContent());
    }

    /** A cart held at the counter is no sale: it has no order, no paper is printed of it, and so it takes no number. */
    public function test_a_held_cart_takes_no_number(): void
    {
        $this->eachMarketHasItsCompany();
        $this->theSeriesIsOn();
        $this->aCartIsHeldAtTheCounterOf(writer: AdminOrderWriter::class, country: 'KW');

        $shelf = app(AdminOrderWriter::class)->getAllHoldOrdersView(Request::create('/pos/hold-orders', 'GET'))->getData(true)['view'];

        $this->assertStringContainsString('60.000KD', $shelf, 'the cart is not on the shelf, so nothing was held');
        $this->assertSame([0, 0], [DB::table('orders')->count(), DB::table(self::NUMBERS)->count()]);
    }
}
