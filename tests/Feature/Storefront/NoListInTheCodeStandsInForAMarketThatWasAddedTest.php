<?php

namespace Tests\Feature\Storefront;

use App\Models\PaymentGatewayAccount;
use App\Services\Address\AddressCountry;
use App\Services\Approvals\SecondApprover;
use App\Services\Markets\MarketRegister;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingMarket;
use App\Services\MyFatoorah\AccountHosts;
use App\Services\Payments\Bnpl\Providers\ProviderUnavailable;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\ConfirmedGatewayPolicy;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Platform\Policy;
use App\Services\SalesChannels\Support\ChannelSettings;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActivatesStorefront;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\TestCase;

/**
 * The lists the code keeps by country know the six. A market that was added from the panel is found through the register where it has an answer of its own, and
 * where nobody has given one the answer is that it is not verified or not offered, and never what holds for another country.
 */
class NoListInTheCodeStandsInForAMarketThatWasAddedTest extends TestCase
{
    use ActivatesStorefront;
    use BuildsTheRegisterOfMarkets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.lifecycle.opens_a_market' => true]);
    }

    /** @return array<string, array{string, string, array<string, string>}> */
    public static function markets(): array
    {
        return [
            'Egypt' => ['egypt', 'EG', ['eg' => 'EG', 'Egypt' => 'EG', 'مصر' => 'EG', 'Jordan' => '']],
            'Jordan' => ['jordan', 'JO', ['JO' => 'JO', 'jordan' => 'JO', 'Egypt' => '']],
        ];
    }

    /** @param array<string, string> $written */
    #[DataProvider('markets')]
    public function test_an_address_and_an_answer_are_filed_under_the_market_once_it_is_in_the_register(string $row, string $code, array $written): void
    {
        foreach (array_keys($written) as $country) {
            $this->assertNull(AddressCountry::isoCode($country), 'before it was added');
        }
        $this->assertFalse(MarketingConsent::isMarket($code));

        $this->addMarket($this->{$row}());

        foreach ($written as $country => $expected) {
            $this->assertSame($expected ?: null, AddressCountry::isoCode($country), $country);
        }
        $this->assertSame([$code], array_keys(AddressCountry::spellingsOf([$code])));
        $this->assertTrue(MarketingConsent::isMarket($code));
        $this->assertContains($code, MarketingMarket::ofEveryShop());
        $this->assertSame($code, MarketingMarket::ofTheShop($code));
    }

    public function test_an_unanswered_question_is_a_no_there_whatever_was_decided_for_the_others(): void
    {
        $this->addMarket($this->egypt());
        config(['marketing.consent.default_policy' => MarketingConsent::POLICY_OPT_OUT]);
        $gate = app(MarketingConsentGate::class);

        $this->assertSame(MarketingConsent::POLICY_OPT_OUT, $gate->policyFor('KW'));
        $this->assertSame(MarketingConsent::POLICY_OPT_IN, $gate->policyFor('EG'));

        config(['marketing.consent.policies.EG' => MarketingConsent::POLICY_OPT_OUT]);
        $this->assertSame(MarketingConsent::POLICY_OPT_OUT, $gate->policyFor('EG'));
    }

    public function test_a_gateway_is_refused_there_until_it_is_confirmed_although_the_register_of_gateways_is_off(): void
    {
        $this->addMarket($this->egypt());
        $this->activateStorefrontFor('EG');
        config(['gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::OFF]);
        $registry = app(GatewayCapabilityRegistry::class);

        $this->assertTrue($registry->confirms(gateway: 'paytabs', country: 'KW', currency: 'KWD'));
        $this->assertFalse($registry->confirms(gateway: 'paytabs', country: 'EG', currency: 'EGP'));
        $this->assertSame([], $registry->confirmedOf(gateways: ['paytabs', 'tabby'], country: 'EG', currency: 'EGP'));
        $this->assertSame(['paytabs', 'tabby'], $registry->confirmedOf(gateways: ['paytabs', 'tabby'], country: 'KW', currency: 'KWD'));

        $this->assertSame(GatewayCapabilityRegistry::NOT_LISTED, $this->refusalInTheShopOf(country: 'EG', currency: 'EGP'));
        $this->assertNull($this->refusalInTheShopOf(country: 'KW', currency: 'KWD'));

        config(['gcc.payments.capabilities.gateways.paytabs.EG' => ['confirmed' => true, 'provider' => 'The provider of the test', 'confirmed_on' => '2026-01-01', 'currencies' => ['EGP'], 'methods' => []]]);
        $this->assertTrue($registry->confirms(gateway: 'paytabs', country: 'EG', currency: 'EGP'));
    }

    public function test_no_key_is_sent_to_a_server_nobody_named_for_the_country(): void
    {
        $this->addMarket($this->egypt());

        $this->assertNull(AccountHosts::baseUrlFor(country: 'EG', environment: GatewayAccountRegistry::ENVIRONMENT_TEST));
        $this->assertNotNull(AccountHosts::baseUrlFor(country: 'KW', environment: GatewayAccountRegistry::ENVIRONMENT_TEST));

        app(TabbyProvider::class)->through($this->tabbyAccountOf('KW'));

        $this->expectException(ProviderUnavailable::class);
        app(TabbyProvider::class)->through($this->tabbyAccountOf('EG'));
    }

    public function test_a_marketplace_that_was_not_listed_for_the_country_does_not_serve_it(): void
    {
        $this->addMarket($this->jordan());

        foreach (['trendyol', 'noon', 'amazon'] as $channel) {
            $this->assertNotContains('JO', ChannelSettings::marketsOf($channel));
        }
    }

    public function test_a_refund_in_its_money_needs_two_people_as_soon_as_any_refund_does(): void
    {
        $approver = fn (): SecondApprover => app(SecondApprover::class);
        $this->addMarket($this->jordan());
        $this->assertSame(['JOD'], MarketRegister::addedCurrencies());
        $this->assertSame(0.0, $approver()->refundAmount('JOD'));

        app(Policy::class)->save(['second_approver_refund_amount_sar' => 500]);
        $this->app->forgetInstance(Policy::class);

        $this->assertSame(500.0, $approver()->refundAmount('SAR'));
        $this->assertSame(0.0, $approver()->refundAmount('KWD'), 'a currency of the six keeps the amount finance gave it, none');
        $this->assertSame(0.0, $approver()->refundAmount('USD'), 'a currency of no market is asked for no second person, as today');
        $this->assertGreaterThan(0.0, $approver()->refundAmount('JOD'));
        $this->assertLessThan(0.001, $approver()->refundAmount('JOD'));
    }

    public function test_a_market_is_called_what_its_row_calls_it_in_the_language_of_the_page(): void
    {
        $this->addMarket($this->egypt());
        $this->addMarket($this->wholesaleShopInEgypt());
        session(['local' => 'sa']);
        $this->assertSame(['مصر', 'Egypt wholesale', 'Kuwait'], array_map(StorefrontChoice::nameOf(...), ['EG', 'XE', 'KW']));

        session(['local' => 'en']);
        $this->assertSame('Egypt', StorefrontChoice::nameOf('EG'));
    }

    private function refusalInTheShopOf(string $country, string $currency): ?string
    {
        return StorefrontResolver::fromConfig()->contextOfRecordedCountry($country)
            ->serve(callback: static fn (): ?string => app(ConfirmedGatewayPolicy::class)->refusalFor(gateway: 'paytabs', currencyCode: $currency));
    }

    private function tabbyAccountOf(string $country): PaymentGatewayAccount
    {
        return (new PaymentGatewayAccount())->forceFill([
            'storefront_country' => $country,
            'gateway' => TabbyProvider::GATEWAY,
            'environment' => GatewayAccountRegistry::ENVIRONMENT_TEST,
            'credentials' => json_encode(array_map(Crypt::encryptString(...), ['secret_key' => 'sk_test_of_the_test', 'merchant_id' => 'merchant'])),
        ]);
    }
}
