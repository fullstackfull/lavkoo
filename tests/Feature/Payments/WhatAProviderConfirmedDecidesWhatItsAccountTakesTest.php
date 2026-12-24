<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Payments\Bnpl\BnplAmountRange;
use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\GatewayAccountWriter;
use App\Services\Payments\GatewayAgreements;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\StorefrontPaymentReadiness;
use App\Services\Storefront\GatewayCurrencyPolicy;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\TestCase;

/**
 * What a provider confirmed for a company's own account with it decides what is taken through that account (D2-05, D2-09), and it is recorded in the
 * panel ({@see \Tests\Feature\StaffScope\TheGatewayAccountsOfTheCompaniesTest} drives the page).
 *
 * Three things are held. What is on record is the WHOLE answer for the account it is on, whatever the platform's own lists say of the gateway. Where
 * nothing is on record every answer is the one it was. And it is the account of ONE country's company: no other country's answer moves with it.
 *
 * Nothing here writes a confirmation into the settings, except the one test that shows the account being asked first.
 */
class WhatAProviderConfirmedDecidesWhatItsAccountTakesTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheCompanyAndAccountTables();
        $this->turnCompanyAccountsOn();
        foreach (['AED' => 0.98, 'QAR' => 0.97, 'USD' => 0.27] as $code => $rate) {
            $this->aCurrency(code: $code, rate: $rate);
        }
        config([
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.payment_accounts.gateways' => $this->shippedGatewayList,
            'gcc.payments.bnpl.mode' => BnplMode::PREPARED,
            'gcc.payments.bnpl.environment' => 'test',
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    private function agree(PaymentGatewayAccount $account, string $currency, ?string $minimum = null, ?string $maximum = null, string $by = 'the provider', string $on = '2026-11-01'): void
    {
        app(GatewayAccountWriter::class)->recordAgreement(account: $account, currency: $currency, agreed: [
            'minimum' => $minimum, 'maximum' => $maximum, 'confirmed_by' => $by, 'confirmed_on' => $on, 'reference' => null,
        ]);
    }

    private function payLaterRefusal(string $country, string $currency, ?string $amount): ?string
    {
        return app(BnplEligibility::class)->refusalFor(TabbyProvider::GATEWAY, $country, $currency, $amount);
    }

    private function isTaken(string $country, string $currency, string $gateway = self::PAYMOB): bool
    {
        return $this->inStorefront($country, fn (): bool => app(GatewayCurrencyPolicy::class)->accepts(gateway: $gateway, currencyCode: $currency));
    }

    /* --------------------------------------------------------------------------- paying later */

    /** The criterion's whole sentence, from the account alone: this storefront, this currency, these amounts. The settings hold no word about any market. */
    public function test_paying_later_is_offered_by_what_the_storefronts_own_account_has_on_record_and_by_nothing_else(): void
    {
        $emirates = $this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae'], gateway: TabbyProvider::GATEWAY);
        $this->anAccountFor(country: 'SA', secrets: ['secret_key' => 'sa'], gateway: TabbyProvider::GATEWAY);
        $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $this->payLaterRefusal('AE', 'AED', '500.00'));

        $this->agree($emirates, currency: 'AED', minimum: '100.00', maximum: '5000.00');

        foreach (['100.00', '500.00', '5000.00'] as $amount) {
            $this->assertNull($this->payLaterRefusal('AE', 'AED', $amount), $amount);
        }
        $this->assertSame(BnplAmountRange::BELOW_MINIMUM, $this->payLaterRefusal('AE', 'AED', '99.99'));
        $this->assertSame(BnplAmountRange::ABOVE_MAXIMUM, $this->payLaterRefusal('AE', 'AED', '5000.01'));
        $this->assertSame(GatewayCapabilityRegistry::CURRENCY_NOT_CONFIRMED, $this->payLaterRefusal('AE', 'USD', '500.00'));
        $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $this->payLaterRefusal('SA', 'SAR', '500.00'), 'Saudi Arabia\'s account has nothing on record');
        $this->assertSame(BnplEligibility::NO_ACCOUNT, $this->payLaterRefusal('QA', 'QAR', '500.00'));

        app(GatewayAccountWriter::class)->recordAgreement(account: $emirates, currency: 'AED', agreed: null);
        $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $this->payLaterRefusal('AE', 'AED', '500.00'), 'taken off the record, it is not offered');
    }

    public function test_an_account_that_is_off_or_of_the_other_environment_offers_nothing_whatever_is_on_its_record(): void
    {
        $live = $this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae'], gateway: TabbyProvider::GATEWAY, environment: 'live');
        $off = $this->anAccountFor(country: 'QA', secrets: ['secret_key' => 'qa'], gateway: TabbyProvider::GATEWAY, active: false);
        $this->agree($live, currency: 'AED', minimum: '100.00', maximum: '5000.00');
        $this->agree($off, currency: 'QAR', minimum: '100.00', maximum: '5000.00');

        $this->assertSame([], app(GatewayAgreements::class)->inForce(gateway: TabbyProvider::GATEWAY, country: 'AE'));
        $this->assertSame(BnplEligibility::NO_ACCOUNT, $this->payLaterRefusal('AE', 'AED', '500.00'));
        $this->assertSame(BnplEligibility::NO_ACCOUNT, $this->payLaterRefusal('QA', 'QAR', '500.00'));

        config(['gcc.payments.bnpl.environment' => 'live']);
        $this->assertNull($this->payLaterRefusal('AE', 'AED', '500.00'));
    }

    /** One server's settings confirm every company at once. An account that has a record of its own is not spoken for by them, in the currency or the amount. */
    public function test_what_is_on_record_with_the_account_is_asked_before_what_the_settings_say(): void
    {
        $emirates = $this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae'], gateway: TabbyProvider::GATEWAY);
        config([
            'gcc.payments.capabilities.gateways.tabby.AE' => [
                'confirmed' => true, 'provider' => 'a setting', 'confirmed_on' => '2026-01-01', 'currencies' => ['AED'], 'methods' => [BnplMode::METHOD],
            ],
            'gcc.payments.bnpl.amount_ranges.tabby.AE.AED' => ['minimum' => '1.00', 'maximum' => '99999.00'],
        ]);
        $this->assertNull($this->payLaterRefusal('AE', 'AED', '50.00'), 'with nothing on record the settings answer, as they always did');

        $this->agree($emirates, currency: 'USD', minimum: '1.00', maximum: '99999.00');
        $this->assertSame(GatewayCapabilityRegistry::CURRENCY_NOT_CONFIRMED, $this->payLaterRefusal('AE', 'AED', '50.00'));

        $this->agree($emirates, currency: 'AED', minimum: '100.00', maximum: '200.00');
        $this->assertSame(BnplAmountRange::BELOW_MINIMUM, $this->payLaterRefusal('AE', 'AED', '50.00'));
    }

    public function test_the_register_says_who_confirmed_the_account_and_the_oldest_of_the_dates(): void
    {
        $emirates = $this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae'], gateway: TabbyProvider::GATEWAY);
        $this->agree($emirates, currency: 'USD', minimum: '1.00', maximum: '2.00', by: 'a letter', on: '2026-10-05');
        $this->agree($emirates, currency: 'AED', minimum: '1.00', maximum: '2.00', by: 'a contract', on: '2026-11-20');

        $row = collect(app(GatewayCapabilityRegistry::class)->entries())->first(static fn (array $row): bool => $row['gateway'] === 'tabby' && $row['country'] === 'AE');

        $this->assertNull($row['refusal']);
        $this->assertSame(['a contract, a letter', '2026-10-05', ['AED', 'USD']], [$row['provider'], $row['confirmed_on'], $row['currencies']]);
    }

    /* ---------------------------------------------------------------------- every other gateway */

    /** Decision 5 of the owner: the currencies of the gateway's ACCOUNT. The platform's list says what a gateway can do, and an account is what it agreed to. */
    public function test_a_gateway_takes_through_an_account_the_currencies_on_its_record_and_no_other(): void
    {
        $emirates = $this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae']);
        $qatar = $this->anAccountFor(country: 'QA', secrets: ['secret_key' => 'qa']);
        $this->assertSame([true, false], [$this->isTaken('AE', 'AED'), $this->isTaken('QA', 'QAR')], 'with nothing on record the platform\'s list answers');

        $this->agree($emirates, currency: 'USD');
        $this->agree($qatar, currency: 'QAR');

        $this->assertFalse($this->isTaken('AE', 'AED'), 'its provider confirmed dollars, and this storefront trades in dirhams');
        $this->assertTrue($this->isTaken('QA', 'QAR'), 'and this one confirmed what no list of the platform has');

        $this->agree($emirates, currency: 'AED');
        $this->assertTrue($this->isTaken('AE', 'AED'));
    }

    /** MyFatoorah settles in the money of the account's market, so an account of its own is an answer, until its record gives another. */
    public function test_a_myfatoorah_account_takes_the_markets_money_until_its_record_says_otherwise(): void
    {
        $emirates = $this->anAccountFor(country: 'AE', secrets: ['api_key' => 'ae'], gateway: GatewayConfigRepository::KEY);
        $this->assertTrue($this->isTaken('AE', 'AED', gateway: GatewayConfigRepository::KEY));

        $this->agree($emirates, currency: 'USD');
        $this->assertFalse($this->isTaken('AE', 'AED', gateway: GatewayConfigRepository::KEY));

        $this->agree($emirates, currency: 'AED');
        $this->assertTrue($this->isTaken('AE', 'AED', gateway: GatewayConfigRepository::KEY));
    }

    /** A page of the panel serves no market, so what it says of a gateway is what the platform's list says, whichever account has something on record. */
    public function test_the_lists_the_panel_reads_are_the_platforms_whatever_an_account_agreed_to(): void
    {
        $catalog = app(PaymentGatewayCatalog::class);
        $platforms = $catalog->declaredCurrencies(key: self::PAYMOB);
        $this->agree($this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae']), currency: 'AED');

        $this->assertSame($platforms, $catalog->declaredCurrencies(key: self::PAYMOB));
        $this->assertSame(['AED'], array_keys($this->inStorefront('AE', static fn (): array => $catalog->declaredCurrencies(key: self::PAYMOB))));
        $this->assertSame($platforms, $this->inStorefront('QA', static fn (): array => $catalog->declaredCurrencies(key: self::PAYMOB)));
    }

    /** With accounts per company off, as it ships, no storefront sells through one, so nothing on their records is read. */
    public function test_nothing_on_record_is_read_while_accounts_per_company_are_off(): void
    {
        $this->agree($this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae']), currency: 'USD');
        config(['gcc.storefronts.payment_accounts.enabled' => false]);
        $this->forgetWhatWasRemembered();

        $agreements = app(GatewayAgreements::class);
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->assertSame([], $agreements->inForce(gateway: self::PAYMOB, country: 'AE'));
        $this->assertSame([], $queries, 'and it costs a checkout no query to be told so');
        $this->assertTrue($this->isTaken('AE', 'AED'));
    }

    /** The check that says whether a market could take a payment at all asks the same record, for a market nobody is being served from. */
    public function test_a_market_is_ready_by_what_its_account_agreed_to_where_that_is_on_record(): void
    {
        $this->thePlatformPaymobRow();
        $emirates = $this->anAccountFor(country: 'AE', secrets: ['secret_key' => 'ae']);
        $qatar = $this->anAccountFor(country: 'QA', secrets: ['secret_key' => 'qa']);
        $gatewayOf = static fn (string $country, string $currency): ?string => app(StorefrontPaymentReadiness::class)->anEligibleGateway(country: $country, currencyCode: $currency);
        $this->assertSame([self::PAYMOB, null], [$gatewayOf('AE', 'AED'), $gatewayOf('QA', 'QAR')], 'with nothing on record the platform\'s list answers');

        $this->agree($emirates, currency: 'USD');
        $this->agree($qatar, currency: 'QAR');

        $this->assertSame([null, self::PAYMOB], [$gatewayOf('AE', 'AED'), $gatewayOf('QA', 'QAR')]);
    }
}
