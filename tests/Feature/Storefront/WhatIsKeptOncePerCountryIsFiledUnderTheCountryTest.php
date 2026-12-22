<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontTax;
use App\Services\Storefront\StorefrontTaxApproval;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

/**
 * A country has one selling company, one gateway account of each kind, one tax setup, and one wallet and one count of points for each customer, however many shops
 * stand in it ({@see \App\Services\Storefront\StorefrontCountry}). An operator who files one of those under a second shop's key is told which country it belongs to and
 * nothing is written, because every reader of such a record asks for the country: the row would answer nobody, and would look like a shop that had been set up.
 *
 * What is the SHOP's own stays the shop's: a second shop in Kuwait has a minimum order of its own, in dinars, beside the one wallet it shares with the Kuwaiti shop.
 */
class WhatIsKeptOncePerCountryIsFiledUnderTheCountryTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsStorefrontMoneyWorld;

    /** The second shop in Saudi Arabia, the default storefront's country, and the second shop in Kuwait, which trades in dinars. */
    private const IN_SAUDI_ARABIA = 'XA';

    private const IN_KUWAIT = 'XB';

    private const FILE_IT_UNDER_SA = 'XA is a second shop in SA, and this is kept once for the country: file it under SA.';

    /** @var list<string> the statements that changed a row since the shops were opened */
    private array $written = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontMoneyWorld();
        (require database_path('migrations/2026_11_28_100000_create_payment_gateway_accounts_table.php'))->up();
        config([
            'gcc.storefronts.countries.' . self::IN_SAUDI_ARABIA => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA'],
            'gcc.storefronts.countries.' . self::IN_KUWAIT => ['path' => 'kw-outlet', 'currency' => 'KWD', 'active' => true, 'country' => 'KW'],
        ]);
        DB::listen(function (QueryExecuted $query): void {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql) === 1) {
                $this->written[] = $query->sql;
            }
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('payment_gateway_accounts');
        $this->dropStorefrontMoneyWorld();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> the command that files the record, and what an operator would type */
    public static function recordsOfACountry(): array
    {
        return [
            'the company that sells there' => ['gcc:legal-entity:upsert', ['country' => 'xa', '--legal-name' => 'Example Outlet LLC']],
            'the account a payment is taken through' => ['gcc:payment-account:upsert', ['country' => 'xa', 'gateway' => 'hyper_pay', 'environment' => 'test']],
            'its tax setup' => ['gcc:storefront:tax', ['country' => 'xa', '--rate' => ['VAT:15']]],
            'the approval of its tax' => ['gcc:storefront:tax-approve', ['country' => 'xa', '--decision' => 'no_tax', '--by' => 'The finance director', '--reference' => 'Opinion 1']],
            'the withdrawal of that approval' => ['gcc:storefront:tax-approve', ['country' => 'xa', '--revoke' => true]],
            'the accounts of its customers\' wallets' => ['wallet:backfill-market-accounts', ['--market' => 'xa', '--write' => true]],
        ];
    }

    /** @param array<string, mixed> $typed */
    #[DataProvider('recordsOfACountry')]
    public function test_a_record_of_the_country_is_refused_under_the_key_of_a_second_shop_and_the_country_is_named(string $command, array $typed): void
    {
        [$exit, $said] = $this->execute($command, $typed);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(self::FILE_IT_UNDER_SA, $said);
        $this->assertSame([], $this->written);
    }

    public function test_the_tax_decision_of_a_country_is_the_decision_of_every_shop_in_it(): void
    {
        $approval = app(StorefrontTaxApproval::class);

        $this->assertFalse($approval->isApproved(self::IN_KUWAIT));

        $this->approveNoTaxFor('KW');

        $this->assertTrue($approval->isApproved(self::IN_KUWAIT));
        $this->assertTrue($approval->isApproved(self::IN_SAUDI_ARABIA), 'and the default storefront\'s country needs none, whichever shop asks');

        $setupReadIn = fn (string $storefront): ?string => $this->inStorefront($storefront, static fn (): ?string => app(StorefrontTax::class)->countryInForce());
        $this->assertSame(['KW', 'KW', null, null], array_map($setupReadIn, ['KW', self::IN_KUWAIT, 'SA', self::IN_SAUDI_ARABIA]), 'null is the platform\'s own setup');
    }

    public function test_a_second_shop_has_a_minimum_order_of_its_own_and_the_limits_of_its_countrys_wallet(): void
    {
        $this->giveStorefrontAmounts('KW', 'KWD', ['minimum_order_amount' => '5.000', 'minimum_add_fund_amount' => '1.500', 'loyalty_point_exchange_rate' => '10']);

        [$exit, $said] = $this->execute('gcc:storefront:money', ['country' => self::IN_KUWAIT, 'setting' => 'minimum_order_amount', 'amount' => '2.5']);
        $this->assertSame(0, $exit, $said);

        $shown = static fn (): array => [getWebConfig('minimum_order_amount'), getWebConfig('minimum_add_fund_amount'), getWebConfig('loyalty_point_exchange_rate')];
        $this->assertSame(['2.500', '1.500', '10'], $this->inStorefront(self::IN_KUWAIT, $shown));
        $this->assertSame(['5.000', '1.500', '10'], $this->inStorefront('KW', $shown));

        $this->written = [];
        foreach (['minimum_add_fund_amount' => '3', 'loyalty_point_exchange_rate' => '20'] as $settingOfTheWallet => $amount) {
            [$exit, $said] = $this->execute('gcc:storefront:money', ['country' => self::IN_KUWAIT, 'setting' => $settingOfTheWallet, 'amount' => $amount]);

            $this->assertSame(1, $exit);
            $this->assertStringContainsString('XB is a second shop in KW, and this is kept once for the country: file it under KW.', $said);
        }
        $this->assertSame([], $this->written);
    }

    /** Its wallet is the platform's, so its prices are the platform's money too: an amount of any other kind could not be paid from it. */
    public function test_a_second_shop_in_the_default_storefronts_country_trades_in_the_platforms_own_money(): void
    {
        $moneyOf = static fn (): array => array_map(getWebConfig(...), ['currency_model', 'system_default_currency', 'minimum_order_amount', 'maximum_add_fund_amount']);

        $this->assertSame($this->inStorefront('SA', $moneyOf), $this->inStorefront(self::IN_SAUDI_ARABIA, $moneyOf));
        $this->assertNotSame($this->inStorefront('SA', $moneyOf), $this->inStorefront(self::IN_KUWAIT, $moneyOf));

        [$exit, $said] = $this->execute('gcc:storefront:money', ['country' => self::IN_SAUDI_ARABIA, 'setting' => 'minimum_order_amount', 'amount' => '5']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('XA is a second shop in SA, the country of the default storefront: its amounts are the platform\'s, set in the admin panel.', $said);
        $this->assertSame([], $this->written);
    }

    public function test_a_second_shop_is_not_made_the_default_storefront(): void
    {
        [$exit, $said] = $this->execute('gcc:storefront:default', ['country' => self::IN_SAUDI_ARABIA, '--by' => 'Owner', '--reason' => 'Test']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('XA is a second shop in SA, and the default storefront is always a country\'s own shop.', $said);
        $this->assertSame([], $this->written);
    }

    /** Nothing else would say why such a shop cannot sell: it is read as a country of its own, which has no company, no addresses and no tax. */
    public function test_the_report_of_a_storefront_says_where_a_second_shop_stands_and_which_entry_is_not_believed(): void
    {
        $standsIn = 'a second shop in SA: its addresses, company, tax, gateways, wallet and points are that country\'s';

        $this->assertStringContainsString($standsIn, $this->execute('gcc:storefront:state', ['country' => self::IN_SAUDI_ARABIA])[1]);
        $this->assertStringNotContainsString('second shop', $this->execute('gcc:storefront:state', ['country' => 'SA'])[1]);

        config(['gcc.storefronts.countries.' . self::IN_SAUDI_ARABIA . '.country' => 'KW']);
        $said = $this->execute('gcc:storefront:state', ['country' => self::IN_SAUDI_ARABIA])[1];

        $this->assertStringContainsString('its entry names the country KW, and nothing reads it', $said);
        $this->assertStringNotContainsString($standsIn, $said);
    }

    /** @return array{0: int, 1: string} */
    private function execute(string $command, array $typed): array
    {
        $exit = Artisan::call($command, $typed);

        return [$exit, Artisan::output()];
    }
}
