<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalAcceptance;
use App\Services\Address\AddressSchema;
use App\Services\Storefront\CheckoutLegalAcceptance;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\KeepsOrderDebugLogClean;

/**
 * GCC-11 and J-15: what a customer agreed to at checkout is written down, against the order it belongs to.
 *
 * `StorefrontLegalAcceptanceRecorder` could write a receipt for a long time and NOTHING CALLED IT: the platform kept no record of what any
 * customer ever agreed to, in any market. These tests drive the real `GET /api/v1/customer/order/place` over HTTP, with a real cart, a real
 * customer, a real saved address and the real middleware stack, and read the rows that were written.
 *
 * The first two tests are the ones that protect what ships. Nothing is required until an operator lists a document type in
 * `gcc.storefronts.legal.explicit_acceptance`, which ships EMPTY, so the Saudi checkout writes nothing and behaves exactly as it does today;
 * and a required type the client did NOT name writes no row, because a receipt for a text nobody was shown would be worse than none.
 */
class CheckoutLegalAcceptanceTest extends ApiAddressTestCase
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontLegalDocuments;
    use KeepsOrderDebugLogClean;

    private const ACCEPTANCE_MIGRATION = '2026_11_24_110000_create_storefront_legal_acceptances_table.php';

    private const PLACE_ORDER = '/api/v1/customer/order/place';

    /** The product each storefront sells, as the six-storefront world seeds them. */
    private const PRODUCT_OF = ['SA' => 1, 'KW' => 3];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSixStorefrontCheckoutWorld();
        $this->buildStorefrontLegalDocumentsTable();
        $this->rememberOrderDebugLog();

        // The feature's own migration, run the way `php artisan migrate --path=…` runs it, so the table is exactly what production gets.
        if (!Schema::hasTable('storefront_legal_acceptances')) {
            (require database_path('migrations/' . self::ACCEPTANCE_MIGRATION))->up();
        }

        DB::table('storefront_legal_acceptances')->delete();
        config(['gcc.storefronts.legal.store_identity' => true]);
    }

    /** The default storefront shows the platform's own page, never a document of the legal store, so its receipt is of that page and needs the migration that lets it name one. */
    private function theDefaultStorefrontShowsItsTerms(): void
    {
        foreach (['2027_03_17_103000_let_a_legal_receipt_name_the_text_that_was_shown', '2025_03_08_201607_create_business_pages_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('business_pages')->insert(['title' => 'Terms', 'slug' => 'terms-and-conditions', 'description' => '<p>The terms</p>', 'status' => 1, 'default_status' => 1]);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    private function requireAcceptanceOf(string ...$types): void
    {
        config(['gcc.storefronts.legal.explicit_acceptance' => $types]);
    }

    /** @return array{0: User, 1: int} the customer and the order they placed, with the types the client says it showed */
    private function placeAnOrderOn(string $country, array $showed = [], string $locale = 'en'): array
    {
        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $country, productId: self::PRODUCT_OF[$country]);

        $query = $showed === [] ? '' : '?' . http_build_query(['accepted_documents' => $showed]);
        $orderId = $this->asCustomer($customer)
            ->withHeader('X-Storefront', $country)
            ->withHeader('lang', $locale)
            ->getJson(self::PLACE_ORDER . $query)
            ->assertOk()
            ->json('order_ids.0');

        return [$customer, (int) $orderId];
    }

    /**
     * Places one order the way a shopper on the WEBSITE places it: cash on delivery, their own saved address in the session, the
     * storefront header their browser sends. A different controller, a different guard and a different request shape from the API's.
     *
     * @return int the order that was placed
     */
    private function placeAWebOrderOn(string $country, array $showed = []): int
    {
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $customer = $this->makeCustomer();
        $address = $this->makeStructuredAddress($this->ids, $customer->id);
        $this->fillTheCartFrom(customer: $customer, country: $country, productId: self::PRODUCT_OF[$country]);

        $this->actingAs($customer, 'customer')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Storefront' => $country])
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->post(route('checkout-complete'), ['payment_method' => 'cash_on_delivery'] + ($showed === [] ? [] : ['accepted_documents' => $showed]))
            ->assertOk()
            ->assertJsonPath('status', 1);

        return (int) DB::table('orders')->orderByDesc('id')->value('id');
    }

    /** @return list<array<string, mixed>> the receipts written, as rows */
    private function receipts(): array
    {
        return StorefrontLegalAcceptance::query()->orderBy('id')->get()->map(static fn (StorefrontLegalAcceptance $row): array => [
            'storefront_country' => $row->storefront_country,
            'document_type' => $row->document_type,
            'locale' => $row->locale,
            'document_version' => $row->document_version,
            'order_id' => $row->order_id,
            'customer_id' => $row->customer_id,
        ])->all();
    }

    public function test_with_no_type_requiring_acceptance_a_checkout_writes_nothing(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        [, $orderId] = $this->placeAnOrderOn('KW', showed: ['terms', 'privacy']);

        $this->assertGreaterThan(0, $orderId, 'the order was placed');
        $this->assertSame([], $this->receipts(), 'nothing is required, so nothing is recorded');
    }

    public function test_a_required_type_the_client_did_not_name_writes_no_receipt(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        [, $orderId] = $this->placeAnOrderOn('KW');

        $this->assertGreaterThan(0, $orderId, 'and the checkout is not refused for it: the gate is an owner decision');
        $this->assertSame([], $this->receipts());
    }

    public function test_a_required_type_the_client_named_is_recorded_against_the_order(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        [$customer, $orderId] = $this->placeAnOrderOn('KW', showed: ['terms']);

        $this->assertSame([[
            'storefront_country' => 'KW',
            'document_type' => 'terms',
            'locale' => 'en',
            'document_version' => 1,
            'order_id' => $orderId,
            'customer_id' => $customer->id,
        ]], $this->receipts());
    }

    /** The hash of the text itself, so what was agreed to can be compared with what the shop serves today. */
    public function test_the_receipt_carries_the_hash_of_the_text_that_was_shown(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $this->placeAnOrderOn('KW', showed: ['terms']);

        $this->assertSame(
            (string) DB::table('storefront_legal_documents')->where(['country_code' => 'KW', 'document_type' => 'terms', 'locale' => 'en'])->value('body_hash'),
            (string) StorefrontLegalAcceptance::query()->value('document_hash'),
        );
    }

    /**
     * **The version clause of the criterion, which the case above proves only for a shop that has published once.** Asserting
     * `'document_version' => 1` on a first publication shows the column is written; it cannot tell the difference between a receipt that
     * tracks the text in force and one that names whatever was published first. A text that is revised is the whole reason a receipt
     * carries a version at all: a dispute asks which wording the customer agreed to, and the answer must be the wording the shop was
     * serving that day.
     */
    public function test_a_receipt_names_the_version_in_force_and_not_the_one_published_first(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $revised = 'The revised KW terms, version two';
        $this->publishLegalDocument(country: 'KW', type: 'terms', overrides: [
            'version' => 2,
            'body' => $revised,
            'body_hash' => hash('sha256', $revised),
            'effective_from' => now()->subHour(),
        ]);

        $this->placeAnOrderOn('KW', showed: ['terms']);

        $this->assertSame(2, (int) StorefrontLegalAcceptance::query()->value('document_version'), 'the receipt names the first version ever published rather than the one the shop serves');
        $this->assertSame(
            hash('sha256', $revised),
            (string) StorefrontLegalAcceptance::query()->value('document_hash'),
            'the receipt carries the version number of the revised text and the hash of the old one, so the two disagree about what was shown',
        );
    }

    /** A revision that has not come into force yet is not what the customer was shown, so it is not what the receipt may name. */
    public function test_a_revision_that_is_not_yet_in_force_is_not_the_version_recorded(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $future = 'The KW terms that start next month';
        $this->publishLegalDocument(country: 'KW', type: 'terms', overrides: [
            'version' => 3,
            'body' => $future,
            'body_hash' => hash('sha256', $future),
            'effective_from' => now()->addMonth(),
        ]);

        $this->placeAnOrderOn('KW', showed: ['terms']);

        $this->assertSame(1, (int) StorefrontLegalAcceptance::query()->value('document_version'), 'a text that does not take effect until next month was recorded as the one the customer accepted');
    }

    public function test_every_required_type_the_client_named_gets_its_own_receipt(): void
    {
        $this->requireAcceptanceOf('terms', 'privacy');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $this->placeAnOrderOn('KW', showed: ['terms', 'privacy']);

        $this->assertSame(['privacy', 'terms'], collect($this->receipts())->pluck('document_type')->sort()->values()->all());
    }

    /**
     * The client may name the PAGE it rendered instead of the type, and the server maps it.
     *
     * A checkout shows a page: both apps and the website link `terms-and-conditions`, `privacy-policy` and, where it exists,
     * `refund-policy`. The TYPE is this platform's own word for what that page is, and the map between them lives in
     * `gcc.storefronts.legal.page_slugs`. A client made to send `terms` would be keeping a second copy of that map, and the copy that
     * drifts is always the client's -- a page renamed here would leave every installed app naming a type for a text it no longer shows.
     */
    public function test_the_page_the_checkout_rendered_is_recorded_as_the_type_it_stands_for(): void
    {
        $this->requireAcceptanceOf('terms', 'privacy');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $this->placeAnOrderOn('KW', showed: ['terms-and-conditions', 'privacy-policy']);

        $this->assertSame(['privacy', 'terms'], collect($this->receipts())->pluck('document_type')->sort()->values()->all());
    }

    /** The two forms mean the same thing, so a client that sends both names for one document still gets one receipt. */
    public function test_a_page_and_its_type_named_together_are_one_claim(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $this->placeAnOrderOn('KW', showed: ['terms', 'terms-and-conditions']);

        $this->assertSame(['terms'], collect($this->receipts())->pluck('document_type')->all());
    }

    /** The map is the SERVER's: a page the configuration does not list stands for nothing, however much it looks like one. */
    public function test_a_page_the_server_does_not_map_stands_for_no_type(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $this->placeAnOrderOn('KW', showed: ['terms-and-conditions-v2', 'our-terms']);

        $this->assertSame([], $this->receipts());
    }

    /** And the mapping follows the configuration rather than a list in this service: rename the page and the new name is what counts. */
    public function test_the_mapping_is_read_from_the_configuration_and_not_from_a_list_in_the_code(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);
        config(['gcc.storefronts.legal.page_slugs.terms' => 'the-rules']);

        $this->placeAnOrderOn('KW', showed: ['the-rules']);

        $this->assertSame(['terms'], collect($this->receipts())->pluck('document_type')->all());
    }

    /** A name the configuration does not require is ignored, whatever the client sends. */
    public function test_a_type_that_is_not_required_is_ignored(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $this->placeAnOrderOn('KW', showed: ['terms', 'something_invented', 'refund']);

        $this->assertSame(['terms'], collect($this->receipts())->pluck('document_type')->all());
    }

    /** The market is the ORDER's, so a receipt and the order it belongs to can never name different markets. */
    public function test_the_receipt_names_the_market_the_order_was_sold_in(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);
        $this->theDefaultStorefrontShowsItsTerms();

        [, $kuwaitiOrder] = $this->placeAnOrderOn('KW', showed: ['terms']);
        [, $saudiOrder] = $this->placeAnOrderOn('SA', showed: ['terms']);

        $byOrder = collect($this->receipts())->pluck('storefront_country', 'order_id')->all();
        $this->assertSame('KW', $byOrder[$kuwaitiOrder]);
        $this->assertSame('SA', $byOrder[$saudiOrder]);
    }

    /** The locale recorded is the one the API answered in -- the  header the customer app already sends -- and not a second claim from the client. */
    public function test_the_receipt_names_the_language_the_text_was_served_in(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $this->placeAnOrderOn('KW', showed: ['terms'], locale: 'ar');

        $this->assertSame('ar', (string) StorefrontLegalAcceptance::query()->value('locale'));
    }

    /** A shop may file its Arabic under a country's flag. The page such a customer reads is the Arabic text, so the receipt is the receipt of that text. */
    #[DataProvider('codesAShopFilesItsArabicUnder')]
    public function test_an_arabic_order_leaves_its_receipt_whatever_code_the_shop_files_arabic_under(string $code): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'english', 'code' => 'en', 'status' => 1, 'default' => true, 'direction' => 'ltr'],
            ['id' => 2, 'name' => 'Arabic', 'code' => $code, 'status' => 1, 'default' => false, 'direction' => 'rtl'],
        ])]);
        clearWebConfigCacheKeys();
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        [, $orderId] = $this->placeAnOrderOn('KW', showed: ['terms'], locale: 'ar');

        $this->assertSame($code, app()->getLocale(), 'the world of this test is not the one it describes');
        $this->assertSame([['ar', $orderId]], array_map(static fn (array $receipt): array => [$receipt['locale'], $receipt['order_id']], $this->receipts()));
    }

    /** @return array<string, array{string}> */
    public static function codesAShopFilesItsArabicUnder(): array
    {
        return ['its language' => ['ar'], 'the flag of Saudi Arabia' => ['sa'], 'the flag of the Emirates' => ['ae'], 'the flag of Syria' => ['sy']];
    }

    /**
     * Each receipt names the market its OWN order records, not the one the request was served from.
     *
     * At the three checkout endpoints the two agree by construction, so the difference is only visible when the rows say different things:
     * the service is asked here for two orders whose rows name different markets, which is what makes reading the order load-bearing
     * rather than decoration.
     */
    public function test_each_receipt_names_the_market_its_own_order_records(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);
        $this->theDefaultStorefrontShowsItsTerms();
        [, $kuwaitiOrder] = $this->placeAnOrderOn('KW', showed: ['terms']);
        DB::table('storefront_legal_acceptances')->delete();
        $saudiOrder = $kuwaitiOrder + 1000;
        DB::table('orders')->insert(['id' => $saudiOrder, 'customer_id' => 1, 'storefront_country' => 'SA', 'order_amount' => 1, 'created_at' => now(), 'updated_at' => now()]);

        app(CheckoutLegalAcceptance::class)->record(
            request: Request::create('/', 'GET', ['accepted_documents' => ['terms']]),
            orderIds: [$kuwaitiOrder, $saudiOrder],
        );

        $this->assertSame(
            [$kuwaitiOrder => 'KW', $saudiOrder => 'SA'],
            collect($this->receipts())->pluck('storefront_country', 'order_id')->all(),
        );
    }

    /** A required text the storefront has not published is a gap in the record, not a lost order. */
    public function test_a_missing_text_does_not_refuse_the_checkout(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', withheldType: 'terms', reviewed: false);

        [, $orderId] = $this->placeAnOrderOn('KW', showed: ['terms']);

        $this->assertGreaterThan(0, $orderId, 'the order exists and may already be paid for');
        $this->assertSame([], $this->receipts());
    }

    /** Identity is kept only when the privacy settings allow it, which the recorder decides and this does not override. */
    public function test_identity_is_not_kept_when_the_settings_refuse_it(): void
    {
        $this->requireAcceptanceOf('terms');
        config(['gcc.storefronts.legal.store_identity' => false]);
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        [, $orderId] = $this->placeAnOrderOn('KW', showed: ['terms']);

        $this->assertNull(StorefrontLegalAcceptance::query()->value('customer_id'));
        $this->assertSame($orderId, (int) StorefrontLegalAcceptance::query()->value('order_id'), 'the order is still named');
    }

    /**
     * The WEBSITE writes a receipt too, and that is the criterion this file exists for (I2-05).
     *
     * The recorder was called from the three `/api/v1` endpoints the customer app posts to, and from nowhere else. A customer buying on
     * the website went through `Web\WebController` instead, which never called it, so the whole web channel placed orders that needed an
     * accepted text and recorded nothing -- and the gap was invisible, because the three paths that were covered were the three with
     * tests. The call now sits inside `OrderManager::generateOrder`, which both controllers go through.
     *
     * This test posts to `/checkout-complete` and reads the row. It fails on the arrangement it replaced.
     */
    public function test_the_website_writes_a_receipt_and_not_only_the_customer_app(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $orderId = $this->placeAWebOrderOn('KW', showed: ['terms']);

        $this->assertSame([[
            'storefront_country' => 'KW',
            'document_type' => 'terms',
            'locale' => 'en',
            'document_version' => 1,
            'order_id' => $orderId,
            'customer_id' => DB::table('orders')->where('id', $orderId)->value('customer_id'),
        ]], $this->receipts(), 'a web order carries its own receipt, naming its own order');
    }

    /** The website obeys the same two gates as the app: nothing required, nothing recorded. */
    public function test_the_website_records_nothing_while_no_type_requires_acceptance(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $orderId = $this->placeAWebOrderOn('KW', showed: ['terms', 'privacy']);

        $this->assertGreaterThan(0, $orderId, 'the order was placed');
        $this->assertSame([], $this->receipts(), 'the shipped configuration requires nothing, so the website is untouched');
    }

    /**
     * One receipt per order and per type, and not two.
     *
     * While the three API endpoints called the service themselves AND the order writer called it, every order of those three endpoints
     * got two identical receipts -- and the table has no unique key to stop it, because a receipt is written once and never updated. Two
     * rows saying the same thing is a corrupt record of consent, not a harmless duplicate: it is the document a regulator would be shown.
     * This is why the outer calls were removed rather than left as belt and braces.
     */
    public function test_one_order_and_one_type_write_exactly_one_receipt(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        [, $orderId] = $this->placeAnOrderOn('KW', showed: ['terms']);

        $this->assertSame(
            1,
            StorefrontLegalAcceptance::query()->where(['order_id' => $orderId, 'document_type' => 'terms'])->count(),
            'exactly one receipt: a second caller writing the same row again is a duplicated record of consent',
        );
    }

    /**
     * A checkout that places no order writes no receipt.
     *
     * The receipt is written inside `generateOrder`'s transaction, so it cannot outlive the order it is about. Proven here from the
     * outside, which is what a test can see: a cart whose stock has gone places nothing, and leaves nothing behind claiming the customer
     * accepted terms for it. What this does NOT prove is the rollback of a refusal raised AFTER the order row was inserted -- that needs
     * a stock race this cannot force -- and the lexical position of the call is pinned instead by
     * {@see \Tests\Unit\Architecture\LegalReceiptHasOneWriterTest}.
     */
    public function test_a_checkout_that_places_no_order_leaves_no_receipt(): void
    {
        $this->requireAcceptanceOf('terms');
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);

        $customer = $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: 'KW', productId: self::PRODUCT_OF['KW']);
        DB::table('products')->where('id', self::PRODUCT_OF['KW'])->update(['current_stock' => 0]);

        $this->asCustomer($customer)
            ->withHeader('X-Storefront', 'KW')
            ->withHeader('lang', 'en')
            ->getJson(self::PLACE_ORDER . '?' . http_build_query(['accepted_documents' => ['terms']]));

        $this->assertSame(0, DB::table('orders')->count(), 'nothing was placed');
        $this->assertSame([], $this->receipts(), 'and nothing records a consent for an order that does not exist');
    }
}
