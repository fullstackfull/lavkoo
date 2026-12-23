<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SellsWithLegalTextsAtTheCheckout;

/**
 * The migration that lets a legal receipt name the text that was shown: the rows there are keep what they hold, it comes off again while nothing depends on it, it is refused
 * once a receipt says something only its columns hold, and until it has run an order is placed as before.
 */
class ALegalReceiptCanNameTheTextThatWasShownTest extends ApiAddressTestCase
{
    use SellsWithLegalTextsAtTheCheckout;

    private const TABLE = 'storefront_legal_acceptances';

    private const COLUMNS = ['shown_version', 'shown_standing', 'page_slug', 'page_saved_at'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildACheckoutWithLegalTexts(receiptsNameTheTextShown: false);
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    public function test_it_adds_its_columns_once_and_keeps_every_receipt(): void
    {
        $this->order(country: 'KW', accepted: 'terms');
        $before = (array) DB::table(self::TABLE)->sole();

        $this->migration()->up();
        $this->migration()->up();

        $this->assertEquals($before + array_fill_keys(self::COLUMNS, null), (array) DB::table(self::TABLE)->sole());
        $this->migration()->down();
        $this->assertEquals($before, (array) DB::table(self::TABLE)->sole());
        $this->assertFalse($this->mayBeEmpty('document_version'));
    }

    /** @return array<string, array{string, string}> the storefront of the order and what its customer's side named */
    public static function receiptsOnlyTheseColumnsCanHold(): array
    {
        return [
            'the version that was named' => ['KW', '[{"type":"terms","version":"1","storefront":"KW","locale":"en"}]'],
            'a version nobody knows' => ['KW', '[{"type":"terms","version":"9","storefront":"KW","locale":"en"}]'],
            'a page of the platform' => ['SA', 'terms-and-conditions'],
        ];
    }

    #[DataProvider('receiptsOnlyTheseColumnsCanHold')]
    public function test_it_is_not_rolled_back_over_a_receipt_that_would_lose_what_it_says(string $country, string $accepted): void
    {
        $this->migration()->up();
        $this->order(country: $country, accepted: $accepted);
        $before = (array) DB::table(self::TABLE)->sole();

        try {
            $this->migration()->down();
            $this->fail('the rollback was not refused');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('Legal acceptances name the text that was shown', $refusal->getMessage());
        }

        $this->assertEquals($before, (array) DB::table(self::TABLE)->sole());
    }

    /** The code may be there before the migration: a known version is recorded as far as the old columns go, and a text they cannot name leaves no receipt that says otherwise. */
    public function test_until_it_has_run_an_order_is_placed_and_no_receipt_names_a_text_that_was_not_shown(): void
    {
        $this->order(country: 'KW', accepted: '[{"type":"terms","version":"1","storefront":"KW","locale":"en"},{"type":"privacy","version":"9","storefront":"KW","locale":"en"}]');
        $this->order(country: 'SA', accepted: 'terms-and-conditions');

        $this->assertSame(2, DB::table('orders')->count());
        $this->assertSame(['terms' => 1], DB::table(self::TABLE)->pluck('document_version', 'document_type')->map(static fn (mixed $version): int => (int) $version)->all());
    }

    private function order(string $country, string $accepted): void
    {
        $customer = DB::table('users')->exists() ? $this->makeCustomer(['email' => 'second@example.test', 'phone' => '+966500000009']) : $this->makeCustomer();
        $this->fillTheCartFrom(customer: $customer, country: $country, productId: self::PRODUCT_OF[$country]);
        $this->asTheApp(customer: $customer, country: $country)->withHeader('lang', 'en')
            ->getJson('/api/v1/customer/order/place?' . http_build_query(['accepted_documents' => $accepted]))->assertOk();
    }

    private function mayBeEmpty(string $column): bool
    {
        return (bool) collect(Schema::getColumns(self::TABLE))->firstWhere('name', $column)['nullable'];
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_03_17_103000_let_a_legal_receipt_name_the_text_that_was_shown.php');
    }
}
