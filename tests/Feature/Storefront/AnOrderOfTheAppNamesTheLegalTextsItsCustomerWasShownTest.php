<?php

namespace Tests\Feature\Storefront;

use App\Models\StorefrontLegalAcceptance;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SellsWithLegalTextsAtTheCheckout;

/**
 * J-329: an order carries the type, the version and the storefront of the legal texts its customer accepted, so that the server records THAT text.
 *
 * Every case reads the pages through the route the app reads them from, sends back what the pages named, in the one string the app sends, and pays through the real route of each
 * way of paying. A payment through a gateway is finished by the hook, in a request that knows nothing of the customer.
 */
class AnOrderOfTheAppNamesTheLegalTextsItsCustomerWasShownTest extends ApiAddressTestCase
{
    use SellsWithLegalTextsAtTheCheckout;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildACheckoutWithLegalTexts();
        foreach (['AE', 'KW'] as $country) {
            $this->publishRequiredLegalDocuments(country: $country, reviewed: false);
        }
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function waysToPay(): array
    {
        return ['on delivery' => ['onDelivery'], 'offline' => ['offline'], 'from the wallet' => ['fromTheWallet'], 'through a gateway' => ['throughAGateway']];
    }

    #[DataProvider('waysToPay')]
    public function test_an_order_records_the_version_and_the_storefront_of_each_text_its_customer_was_shown(string $pay): void
    {
        $shown = $this->whatThePagesNamed(country: 'KW');
        $this->$pay(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: $shown);

        $inForce = ['market' => 'KW', 'version' => 1, 'named' => '1', 'standing' => 'in_force', 'locale' => 'en'];
        $this->assertSame(['privacy' => $inForce, 'terms' => $inForce], $this->receiptsByType());
        $this->assertTheReceiptsAreOfTheOneOrder(receipts: 2);
        $this->assertSame($this->hashOf(version: 1), StorefrontLegalAcceptance::query()->where('document_type', 'terms')->value('document_hash'));
    }

    #[DataProvider('waysToPay')]
    public function test_a_text_republished_after_the_customer_read_it_is_recorded_as_the_version_they_read(string $pay): void
    {
        $shown = $this->whatThePagesNamed(country: 'KW');
        $customer = $this->aCustomerWithABasketOf('KW');
        $this->publishTheNextVersion(country: 'KW');

        $this->$pay(customer: $customer, country: 'KW', accepted: $shown);

        $this->assertSame(['market' => 'KW', 'version' => 1, 'named' => '1', 'standing' => 'replaced', 'locale' => 'en'], $this->receiptsByType()['terms']);
        $this->assertSame($this->hashOf(version: 1), StorefrontLegalAcceptance::query()->where('document_type', 'terms')->value('document_hash'));
        $this->assertSame('in_force', $this->receiptsByType()['privacy']['standing'], 'the text that was not republished');
    }

    /** The money may arrive long after the customer read the page. */
    public function test_a_text_republished_while_the_customer_is_paying_is_recorded_as_the_version_they_read(): void
    {
        $this->startThroughAGateway(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: $this->whatThePagesNamed(country: 'KW'));
        $this->publishTheNextVersion(country: 'KW');
        $this->theMoneyArrives();

        $this->assertSame([1, 'replaced'], [$this->receiptsByType()['terms']['version'], $this->receiptsByType()['terms']['standing']]);
    }

    /** @return array<string, array{string}> */
    public static function versionsNobodyWasShown(): array
    {
        return ['a number never published' => ['9'], 'not a number' => ['latest'], 'a draft' => ['3'], 'a text that starts next month' => ['4'], 'one nobody approved' => ['5']];
    }

    #[DataProvider('versionsNobodyWasShown')]
    public function test_a_version_nobody_was_shown_is_recorded_as_unknown_and_never_as_the_one_in_force(string $version): void
    {
        $this->publishTheNextVersion(country: 'KW', version: 3, overrides: ['status' => 'draft']);
        $this->publishTheNextVersion(country: 'KW', version: 4, overrides: ['effective_from' => now()->addMonth()]);
        $this->publishTheNextVersion(country: 'KW', version: 5, overrides: ['approved_at' => null, 'approved_by' => null, 'effective_from' => now()->subMonth()]);
        $this->assertCount(2, $this->whatThePagesNamed(country: 'KW'), 'a text is in force, and it is not the one that was named');

        $this->onDelivery(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: [['type' => 'terms', 'version' => $version, 'storefront' => 'KW', 'locale' => 'en']]);

        $this->assertSame(['terms' => ['market' => 'KW', 'version' => null, 'named' => $version, 'standing' => 'unknown', 'locale' => 'en']], $this->receiptsByType());
        $receipt = StorefrontLegalAcceptance::query()->sole();
        $this->assertSame([null, null], [$receipt->legal_document_id, $receipt->document_hash]);
    }

    /** The names the pages answer with are the file the customer app's own test reads ({@see \Tests\Feature\Storefront\TheConfigRouteSendsTheMoneyBlockTheAppReadsTest} says why). */
    public function test_the_pages_name_their_texts_as_the_file_the_app_reads_says(): void
    {
        $headers = ['X-Storefront' => 'KW', 'lang' => 'en'];
        $this->serveAsHttpRequest(uri: '/api/v1/business-pages', headers: $headers);
        $pages = $this->withHeaders($headers)->getJson('/api/v1/business-pages?type=default')->assertOk()->json();

        $this->assertSame(
            json_decode((string) file_get_contents(base_path('tests/Fixtures/contracts/legal-texts-kw.json')), associative: true),
            array_map(static fn (array $page): array => ['slug' => $page['slug'], 'legal_text' => $page['legal_text']], $pages),
        );
    }

    public function test_a_text_withdrawn_after_the_customer_read_it_is_recorded_as_withdrawn(): void
    {
        $shown = $this->whatThePagesNamed(country: 'KW');
        DB::table('storefront_legal_documents')->where(['country_code' => 'KW', 'document_type' => 'terms'])->update(['revoked_at' => now()]);

        $this->onDelivery(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: $shown);

        $this->assertSame([1, 'revoked'], [$this->receiptsByType()['terms']['version'], $this->receiptsByType()['terms']['standing']]);
    }

    #[DataProvider('waysToPay')]
    public function test_the_texts_of_another_storefront_are_not_accepted_as_this_ones(string $pay): void
    {
        $ofTheEmirates = $this->whatThePagesNamed(country: 'AE');

        $this->$pay(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: $ofTheEmirates);

        $this->assertSame([['terms', 'AE'], ['privacy', 'AE']], array_map(static fn (array $text): array => [$text['type'], $text['storefront']], $ofTheEmirates));
        $this->assertSame([], $this->receiptsByType());
        $this->assertTheReceiptsAreOfTheOneOrder(receipts: 0);
    }

    // ---- a build of the app that knows no version -------------------------------------------------------------------------------------

    #[DataProvider('waysToPay')]
    public function test_a_build_that_names_no_version_leaves_the_receipt_it_always_has(string $pay): void
    {
        $this->publishTheNextVersion(country: 'KW');

        $this->$pay(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: 'terms-and-conditions,privacy-policy');

        $this->assertSame(['market' => 'KW', 'version' => 2, 'named' => null, 'standing' => null, 'locale' => 'en'], $this->receiptsByType()['terms']);
        $this->assertTheReceiptsAreOfTheOneOrder(receipts: 2);
    }

    /** A text the page hides was read by nobody, whichever row of it is the newest. */
    public function test_a_build_that_names_no_version_leaves_no_receipt_of_a_text_that_is_not_shown(): void
    {
        $this->publishTheNextVersion(country: 'KW', overrides: ['approved_at' => null, 'approved_by' => null]);

        $this->onDelivery(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: 'terms-and-conditions');

        $this->assertSame([], $this->receiptsByType());
        $this->assertSame(1, DB::table('orders')->count());
    }

    // ---- the platform's own pages, which the default storefront shows -----------------------------------------------------------------

    #[DataProvider('waysToPay')]
    public function test_a_page_of_the_platform_is_recorded_as_that_page_and_never_as_a_document_nobody_saw(string $pay): void
    {
        $this->publishRequiredLegalDocuments(country: 'SA', reviewed: false);

        $shown = $this->whatThePagesNamed(country: 'SA');
        $this->$pay(customer: $this->aCustomerWithABasketOf('SA'), country: 'SA', accepted: $shown);

        $hash = hash('sha256', "<p>The platform's terms-and-conditions</p>");
        $receipt = StorefrontLegalAcceptance::query()->where('document_type', 'terms')->sole();
        $this->assertSame(['market' => 'SA', 'version' => null, 'named' => $hash, 'standing' => 'in_force', 'locale' => 'en'], $this->receiptsByType()['terms']);
        $this->assertSame([null, $hash, 'terms-and-conditions'], [$receipt->legal_document_id, $receipt->document_hash, $receipt->page_slug]);
        $this->assertSame('2026-01-02 03:04:05', $receipt->page_saved_at->format('Y-m-d H:i:s'));
        $this->assertTheReceiptsAreOfTheOneOrder(receipts: 2);
    }

    public function test_a_page_of_the_platform_changed_after_the_customer_read_it_is_not_recorded_as_the_page_of_now(): void
    {
        $shown = $this->whatThePagesNamed(country: 'SA');
        DB::table('business_pages')->where('slug', 'terms-and-conditions')->update(['description' => '<p>Other terms</p>']);
        Cache::flush();

        $this->onDelivery(customer: $this->aCustomerWithABasketOf('SA'), country: 'SA', accepted: $shown);

        $receipt = StorefrontLegalAcceptance::query()->where('document_type', 'terms')->sole();
        $this->assertSame(['unknown', null, null], [$receipt->shown_standing, $receipt->document_hash, $receipt->page_saved_at]);
        $this->assertSame(hash('sha256', "<p>The platform's terms-and-conditions</p>"), $receipt->shown_version);
    }

    /** The legal store may keep the words of a page under a number, and then the page that was changed can still be named. */
    public function test_a_page_whose_words_the_legal_store_keeps_is_recorded_with_the_number_they_have_there(): void
    {
        $words = "<p>The platform's terms-and-conditions</p>";
        $this->publishLegalDocument(country: 'SA', type: 'terms', overrides: ['version' => 7, 'body' => $words, 'body_hash' => hash('sha256', $words)]);
        $shown = $this->whatThePagesNamed(country: 'SA');
        DB::table('business_pages')->where('slug', 'terms-and-conditions')->update(['description' => '<p>Other terms</p>']);

        $this->onDelivery(customer: $this->aCustomerWithABasketOf('SA'), country: 'SA', accepted: $shown);

        $this->assertSame([7, 'replaced'], [$this->receiptsByType()['terms']['version'], $this->receiptsByType()['terms']['standing']]);
    }

    // ---- the language ----------------------------------------------------------------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function codesAShopFilesItsArabicUnder(): array
    {
        return ['its language' => ['ar'], 'the flag of Saudi Arabia' => ['sa'], 'the flag of Syria' => ['sy']];
    }

    /** The gateway speaks no visitor's language, so the language is kept with the payment. */
    #[DataProvider('codesAShopFilesItsArabicUnder')]
    public function test_the_order_of_a_gateway_records_the_language_the_text_was_read_in(string $code): void
    {
        $this->theShopFilesItsArabicUnder($code);

        foreach (['by name alone' => 'terms-and-conditions', 'as the page named it' => null] as $how => $accepted) {
            DB::table('orders')->delete();
            DB::table('payment_requests')->delete();
            StorefrontLegalAcceptance::query()->toBase()->delete();
            $customer = User::query()->first() ?? $this->makeCustomer(['wallet_balance' => 1000]);
            $this->fillTheCartFrom(customer: $customer, country: 'KW', productId: self::PRODUCT_OF['KW']);

            $this->startThroughAGateway(customer: $customer, country: 'KW', accepted: $accepted ?? $this->whatThePagesNamed(country: 'KW', language: 'ar'), language: 'ar');
            app()->setLocale('en');
            $this->theMoneyArrives();

            $this->assertSame('ar', $this->receiptsByType()['terms']['locale'] ?? null, $how);
        }
    }

    // ---- what the order does not take from elsewhere ----------------------------------------------------------------------------------

    public function test_the_request_that_delivers_the_callback_cannot_say_what_was_accepted(): void
    {
        $this->startThroughAGateway(customer: $this->aCustomerWithABasketOf('KW'), country: 'KW', accepted: '');
        request()->merge(['accepted_documents' => ['terms']]);
        $this->theMoneyArrives();

        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame([], $this->receiptsByType());
    }

    public function test_while_no_acceptance_is_asked_for_the_pages_and_the_payment_say_nothing_of_it(): void
    {
        config(['gcc.storefronts.legal.explicit_acceptance' => (require config_path('gcc.php'))['storefronts']['legal']['explicit_acceptance']]);

        $this->assertSame([], $this->whatThePagesNamed(country: 'SA'));

        $this->throughAGateway(customer: $this->aCustomerWithABasketOf('SA'), country: 'SA', accepted: 'terms-and-conditions');

        $this->assertArrayNotHasKey('accepted_documents', (array) json_decode((string) DB::table('payment_requests')->value('additional_data'), associative: true));
        $this->assertSame([], $this->receiptsByType());
    }

    // ---- what the app does -----------------------------------------------------------------------------------------------------------

    /** @return list<array<string, string>> what the pages of the storefront say of their texts, as the app keeps it */
    private function whatThePagesNamed(string $country, string $language = 'en'): array
    {
        $headers = ['X-Storefront' => $country, 'lang' => $language];
        // The route is asked over HTTP: a console process, which a test is, serves no storefront.
        $this->serveAsHttpRequest(uri: '/api/v1/business-pages', headers: $headers);
        $pages = $this->withHeaders($headers)->getJson('/api/v1/business-pages')->assertOk()->json();

        return array_values(array_filter(
            array_column($pages, 'legal_text'),
            static fn (array $text): bool => in_array($text['type'], ['terms', 'privacy'], true),
        ));
    }

    private function onDelivery(User $customer, string $country, array|string $accepted): void
    {
        $this->orderOfTheApp($customer, $country)->getJson('/api/v1/customer/order/place?' . http_build_query($this->bodyWith($accepted)))->assertOk();
    }

    private function fromTheWallet(User $customer, string $country, array|string $accepted): void
    {
        $this->orderOfTheApp($customer, $country)->getJson('/api/v1/customer/order/place-by-wallet?' . http_build_query($this->bodyWith($accepted)))->assertOk();
    }

    private function offline(User $customer, string $country, array|string $accepted): void
    {
        DB::table('offline_payment_methods')->where('id', self::OFFLINE_METHOD)->update(['storefront_country' => $country]);
        $this->orderOfTheApp($customer, $country)->postJson('/api/v1/customer/order/place-by-offline-payment', $this->bodyWith($accepted) + [
            'method_id' => self::OFFLINE_METHOD, 'method_informations' => base64_encode('{}'),
        ])->assertOk();
    }

    private function throughAGateway(User $customer, string $country, array|string $accepted): void
    {
        $this->startThroughAGateway(customer: $customer, country: $country, accepted: $accepted);
        $this->theMoneyArrives();
    }

    /** The request that follows is the gateway's: no header of the app, and none of its fields. */
    private function startThroughAGateway(User $customer, string $country, array|string $accepted, string $language = 'en'): void
    {
        $this->orderOfTheApp($customer, $country, $language)->postJson('/api/v1/digital-payment', $this->bodyWith($accepted) + [
            'payment_method' => 'hyper_pay', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0,
        ])->assertOk();
        $this->assertSame(1, DB::table('payment_requests')->count(), 'the payment was not started');
        $this->flushHeaders();
        request()->replace([]);
    }

    private function orderOfTheApp(User $customer, string $country, string $language = 'en'): static
    {
        return $this->asTheApp(customer: $customer, country: $country)->withHeader('lang', $language);
    }

    /** @return array{accepted_documents: string} one string for every way of paying: a query string carries no list of the app's */
    private function bodyWith(array|string $accepted): array
    {
        return ['accepted_documents' => is_string($accepted) ? $accepted : json_encode($accepted)];
    }

    private function theShopFilesItsArabicUnder(string $code): void
    {
        $this->setSetting('language', json_encode([
            ['id' => 1, 'name' => 'english', 'code' => 'en', 'status' => 1, 'default' => true, 'direction' => 'ltr'],
            ['id' => 2, 'name' => 'Arabic', 'code' => $code, 'status' => 1, 'default' => false, 'direction' => 'rtl'],
        ]));
        Cache::flush();
    }

    private function hashOf(int $version): string
    {
        return (string) DB::table('storefront_legal_documents')
            ->where(['country_code' => 'KW', 'document_type' => 'terms', 'locale' => 'en', 'version' => $version])->value('body_hash');
    }
}
