<?php

namespace Tests\Support;

use App\Models\StorefrontLegalAcceptance;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The six-storefront checkout world with the legal texts a customer reads before paying: the platform's own pages, a storefront's texts, the terms and the privacy policy
 * marked as needing acceptance, and every way of paying open. The storefronts keep the platform's money here, because which gateway and which wallet may take a market's own
 * currency is not what is asked. For a test case that extends ApiAddressTestCase.
 */
trait SellsWithLegalTextsAtTheCheckout
{
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontLegalDocuments;
    use KeepsOrderDebugLogClean;
    use OffersOneGateway;

    protected const OFFLINE_METHOD = 1;

    protected const THE_PAGES = ['terms-and-conditions', 'privacy-policy', 'refund-policy'];

    /** The product each storefront sells, as the six-storefront world seeds them. */
    protected const PRODUCT_OF = ['SA' => 1, 'AE' => 2, 'KW' => 3];

    protected function buildACheckoutWithLegalTexts(bool $receiptsNameTheTextShown = true): void
    {
        $this->buildSixStorefrontCheckoutWorld();
        $this->rememberOrderDebugLog();
        $this->buildStorefrontLegalDocumentsTable();
        $this->runShippedMigrations(...[
            '2026_11_24_110000_create_storefront_legal_acceptances_table',
            '2025_03_08_201607_create_business_pages_table',
            '2025_03_08_204555_create_attachments_table',
            ...$receiptsNameTheTextShown ? ['2027_03_17_103000_let_a_legal_receipt_name_the_text_that_was_shown'] : [],
        ]);
        foreach (self::THE_PAGES as $slug) {
            DB::table('business_pages')->insert([
                'title' => $slug, 'slug' => $slug, 'description' => "<p>The platform's {$slug}</p>", 'status' => 1, 'default_status' => 1,
                'created_at' => '2026-01-02 03:04:05', 'updated_at' => '2026-01-02 03:04:05',
            ]);
        }
        $this->openEveryWayOfPaying();
        config([
            'gcc.storefronts.currency.enabled' => false,
            'gcc.storefronts.legal.store_identity' => true,
            'gcc.storefronts.legal.explicit_acceptance' => ['terms', 'privacy'],
        ]);
        Cache::flush();
    }

    private function runShippedMigrations(string ...$names): void
    {
        foreach ($names as $name) {
            (require database_path("migrations/{$name}.php"))->up();
        }
    }

    private function openEveryWayOfPaying(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('transaction_id')->nullable();
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('admin_bonus', 40, 20)->default(0);
            $table->decimal('balance', 40, 20)->default(0);
            foreach (['transaction_type', 'reference', 'payment_method'] as $word) {
                $table->string($word)->nullable();
            }
            $table->timestamps();
        });
        Schema::table('offline_payment_methods', fn (Blueprint $table) => $table->string('storefront_country', 2)->nullable());
        DB::table('offline_payment_methods')->insert([
            'id' => self::OFFLINE_METHOD, 'method_name' => 'Bank transfer', 'status' => 1,
            'method_informations' => json_encode([['customer_input' => 'transaction_number', 'customer_placeholder' => 'Number', 'is_required' => 1]]),
        ]);
        foreach (['cash_on_delivery', 'digital_payment', 'offline_payment'] as $method) {
            $this->setSetting($method, '{"status":"1"}');
        }
        $this->setSetting('wallet_status', '1');
    }

    protected function aCustomerWithABasketOf(string $country): User
    {
        $customer = $this->makeCustomer(['wallet_balance' => 1000]);
        $this->fillTheCartFrom(customer: $customer, country: $country, productId: self::PRODUCT_OF[$country]);

        return $customer;
    }

    /** The next version of a storefront's text, in force from now on. */
    protected function publishTheNextVersion(string $country, string $type = 'terms', int $version = 2, string $locale = 'en', array $overrides = []): void
    {
        $body = "The {$type} of {$country}, version {$version}, in {$locale}";

        $this->publishLegalDocument(country: $country, type: $type, locale: $locale, overrides: $overrides + [
            'version' => $version, 'body' => $body, 'body_hash' => hash('sha256', $body), 'effective_from' => now()->subMinute(),
        ]);
        Cache::flush();
    }

    protected function theMoneyArrives(): void
    {
        DB::table('payment_requests')->update(['is_paid' => 1, 'transaction_id' => 'TXN-1']);

        digital_payment_success((array) DB::table('payment_requests')->sole());
    }

    /**
     * What the receipts say of the texts, by document type.
     *
     * @return array<string, array{market: string, version: ?int, named: ?string, standing: ?string, locale: string}>
     */
    protected function receiptsByType(): array
    {
        return StorefrontLegalAcceptance::query()->orderBy('document_type')->get()->mapWithKeys(static fn (StorefrontLegalAcceptance $receipt): array => [
            $receipt->document_type => [
                'market' => $receipt->storefront_country,
                'version' => $receipt->document_version,
                'named' => $receipt->shown_version,
                'standing' => $receipt->shown_standing,
                'locale' => $receipt->locale,
            ],
        ])->all();
    }

    /** One order was placed, and every receipt there is is of that order. */
    protected function assertTheReceiptsAreOfTheOneOrder(int $receipts): void
    {
        $order = (int) DB::table('orders')->sole()->id;

        $this->assertSame(array_fill(0, $receipts, $order), StorefrontLegalAcceptance::query()->pluck('order_id')->map(static fn (mixed $id): int => (int) $id)->all());
    }
}
