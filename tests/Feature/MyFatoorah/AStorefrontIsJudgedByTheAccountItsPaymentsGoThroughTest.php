<?php

namespace Tests\Feature\MyFatoorah;

use App\Models\Currency;
use App\Services\MyFatoorah\GatewayAvailability;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\MyFatoorah\Money;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\ThreeDecimalGateways;
use App\Services\Storefront\GatewayCurrencyPolicy;
use App\Services\Storefront\StorefrontResolver;
use PHPUnit\Framework\Attributes\DataProvider;

use function App\Utils\payment_gateways;

/**
 * D2-07: WHETHER A STOREFRONT MAY OFFER THIS GATEWAY IS ASKED OF THE ACCOUNT ITS PAYMENTS WOULD GO THROUGH, and of no other.
 *
 * Kuwait's company has an account of its own here and the Saudi storefront sells through the platform's, as it does today. So what one of the two is
 * missing takes the method off one checkout and leaves it on the other, and a payment that is started is judged by the same account.
 *
 * `payment_gateways()` is the list both the website's checkout and the app's configuration read.
 */
class AStorefrontIsJudgedByTheAccountItsPaymentsGoThroughTest extends SeveralMerchantsTestCase
{
    /**
     * What is missing, whether Kuwait and Saudi Arabia are offered the method then, and whether a Kuwaiti payment placed before that is still started.
     *
     * @return array<string, array{string, bool, bool, bool}>
     */
    public static function whatIsMissing(): array
    {
        return [
            'nothing' => ['nothing', true, true, true],
            'the platform\'s key' => ['platform key', true, false, true],
            'the platform\'s signing secret' => ['platform secret', true, false, true],
            'the platform\'s currency' => ['riyal', true, false, true],
            'the Kuwaiti account\'s key' => ['key', false, true, false],
            'the Kuwaiti account\'s signing secret' => ['secret', false, true, false],
            'a host for Kuwait' => ['host', false, true, false],
            'the dinar, switched off in the store' => ['dinar', false, true, false],
            'anybody\'s word that this gateway takes three decimals' => ['verified', false, true, false],
            'the counting of a dinar in fils' => ['fils', false, true, false],
            // The storefront would charge riyals from here on. The payment placed before is in dinars, which is what its account takes.
            'the storefront\'s own currency' => ['own currency', false, true, true],
            'the gateway\'s switch in the panel' => ['panel', false, false, false],
            'the deployment\'s switch' => ['deployment', false, false, false],
        ];
    }

    #[DataProvider('whatIsMissing')]
    public function test_what_one_account_is_missing_takes_the_method_off_its_own_storefront_only(
        string $missing,
        bool $offeredInKuwait,
        bool $offeredInSaudiArabia,
        bool $isStarted,
    ): void {
        $this->turnCompanyAccountsOn();
        $kuwaiti = $this->anAccountFor(country: 'KW', webhookSecret: 'kuwaiti-secret', token: 'kuwaiti-token', environment: 'live');
        ['placed' => $placed] = $this->placedIn('KW', ['placed' => 12.345]);

        match ($missing) {
            'nothing' => null,
            'platform key' => $this->thePlatformsSettingsWithout('api_key'),
            'platform secret' => $this->thePlatformsSettingsWithout('webhook_secret'),
            'riyal' => Currency::query()->where('code', 'SAR')->update(['status' => 0]),
            'key' => app(GatewayAccountSecrets::class)->put(account: $kuwaiti, secrets: [], clear: ['api_key']),
            'secret' => app(GatewayAccountSecrets::class)->put(account: $kuwaiti, secrets: [], clear: [GatewayAccountSecrets::WEBHOOK_SECRET]),
            'host' => config(['myfatoorah.account_hosts.KW.live' => null]),
            'dinar' => Currency::query()->where('code', 'KWD')->update(['status' => 0]),
            'verified' => config([ThreeDecimalGateways::SETTING => []]),
            'fils' => config([Money::SWITCH => false]),
            'own currency' => config(['gcc.storefronts.currency.enabled' => false]),
            'panel' => $this->configureGateway(mode: 'live', apiKey: null, webhookSecret: null, active: false),
            'deployment' => config(['myfatoorah.enabled' => false]),
        };
        $this->flushTheAccountRegistries();
        GatewayAvailability::flushCurrencyCache();

        $this->assertSame($offeredInKuwait, $this->isOfferedIn('KW'), 'in Kuwait');
        $this->assertSame($offeredInSaudiArabia, $this->isOfferedIn('SA'), 'in Saudi Arabia');

        $answer = $this->start($placed);
        $this->assertSent($isStarted ? [$this->aStart(self::KUWAITI, '12.345 KWD')] : []);
        $isStarted ? $answer->assertRedirectContains('portal.myfatoorah.com') : $answer->assertRedirect(route('payment-fail'));
    }

    /**
     * A storefront whose company has no account of its own is judged by the platform's, which takes riyals.
     *
     * One that trades in the platform's money is offered the method exactly as before. One that trades in dinars is not: its payment is refused when it
     * starts, and a method that is refused is not offered.
     */
    public function test_a_storefront_with_no_account_of_its_own_is_judged_by_the_platforms(): void
    {
        $this->turnCompanyAccountsOn();
        $this->assertSame([true, false], [$this->isOfferedIn('SA'), $this->isOfferedIn('KW')], 'no account is registered for Kuwait');

        $this->anAccountFor(country: 'KW', webhookSecret: 'secret', token: 'kuwaiti-token', environment: 'live');
        $this->assertSame([true, true], [$this->isOfferedIn('SA'), $this->isOfferedIn('KW')]);

        config(['gcc.storefronts.payment_accounts.enabled' => false]);
        $this->assertSame([true, false], [$this->isOfferedIn('SA'), $this->isOfferedIn('KW')], 'the companies\' accounts are switched off');

        config(['gcc.storefronts.currency.enabled' => false]);
        $this->assertSame([true, true], [$this->isOfferedIn('SA'), $this->isOfferedIn('KW')], 'both charge riyals through the platform\'s account');
    }

    /** A payment is refused where it is not in the currency its account settles in, before anything is sent: whose account it is changes nothing. */
    public function test_a_payment_in_a_currency_its_account_does_not_settle_in_is_not_started(): void
    {
        [self::SAUDI => $saudi, self::KUWAITI => $kuwaiti] = $this->openTheCompanysAccounts();

        foreach ([
            'riyals through the Kuwaiti account' => $this->aPaymentStampedWith($kuwaiti, ['currency_code' => 'SAR']),
            'dinars through the Saudi account' => $this->aPaymentStampedWith($saudi, ['currency_code' => 'KWD']),
            'dinars through the platform\'s' => $this->makePaymentRequest(['currency_code' => 'KWD']),
        ] as $what => $payment) {
            $this->start($payment)->assertRedirect(route('payment-fail'));
            $this->assertSent([], $what);
        }
    }

    /**
     * The currencies a gateway declares are the platform's list, and the dirham, the Qatari riyal, the Bahraini dinar and the Omani rial are not on it.
     * A market whose company has its own account pays in its own money, and one whose company has none is refused as it always was.
     */
    public function test_a_market_pays_in_its_own_money_where_its_company_has_an_account_and_nowhere_else(): void
    {
        $this->turnCompanyAccountsOn();
        $isAccepted = fn (string $country, string $currency): bool => $this->servedIn($country, fn (): bool => app(GatewayCurrencyPolicy::class)
            ->accepts(gateway: GatewayConfigRepository::KEY, currencyCode: $currency));

        foreach (['AE' => 'AED', 'QA' => 'QAR', 'BH' => 'BHD', 'OM' => 'OMR'] as $country => $currency) {
            $this->assertFalse($isAccepted($country, $currency), "{$currency} before the company has an account");
            $this->anAccountFor(country: $country, webhookSecret: 'secret', token: $country, environment: 'live');
            $this->assertTrue($isAccepted($country, $currency), "{$currency} through the company's own account");
            $this->assertFalse($isAccepted($country, 'SAR'), "riyals in {$country}");
        }
    }

    private function isOfferedIn(string $country): bool
    {
        return $this->servedIn($country, fn (): bool => payment_gateways()->contains('key_name', GatewayConfigRepository::KEY));
    }

    /** Asked the way a request of this storefront asks it. A fresh reading of the settings each time, as a request has. */
    private function servedIn(string $country, callable $question): mixed
    {
        app()->forgetInstance(GatewayConfigRepository::class);

        return StorefrontResolver::fromConfig()->context(explicitChoice: $country)->serve($question);
    }

    private function thePlatformsSettingsWithout(string $secret): void
    {
        $this->configRepo()->save(clearSecrets: [$secret], secretsMode: 'live');
    }
}
