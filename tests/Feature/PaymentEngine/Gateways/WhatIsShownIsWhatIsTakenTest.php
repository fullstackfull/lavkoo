<?php

namespace Tests\Feature\PaymentEngine\Gateways;

use App\Exceptions\GatewayNotConfirmedForMarketException;
use App\Exceptions\StorefrontPaymentNotSupportedException;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\MethodsThisMarketCanCollectWith;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\TestCase;

/**
 * A gateway a market shows is one the server starts a payment with, and one it hides is one the server refuses: the same gateways, asked both ways, in every
 * market. And every page that hands a customer a list of gateways takes it from the one service that was asked here, or is named below as one that does not yet.
 */
class WhatIsShownIsWhatIsTakenTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;

    /**
     * Pages that hand a customer every gateway that is switched on, without asking what the market can collect with. While there is one market that is the same
     * list. They belong to the part "Doors" and are asked for in docs/payments/gateways.md: a line leaves this list with its page, and none is added.
     */
    private const SHOW_EVERYTHING = [
        'app/Http/Controllers/Web/UserProfileController.php',
        'app/Http/Controllers/Web/UserWalletController.php',
    ];

    /** They ask whether a gateway is on or ready, and show nobody a list. */
    private const SHOW_NOTHING = [
        'app/Http/Middleware/EnsureGatewayTakesThisPayment.php',
        'app/Services/Features/FeatureRegistry.php',
        'app/Services/Payments/StorefrontPaymentReadiness.php',
        'app/Http/Controllers/Customer/PaymentController.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheCompanyAndAccountTables();
        $this->turnCompanyAccountsOn();
        config(['gcc.storefronts.currency.enabled' => true, 'gcc.storefronts.payment_accounts.gateways' => $this->shippedGatewayList]);
        foreach (['SAR', 'AED', 'KWD', 'QAR', 'BHD', 'OMR', 'USD'] as $currency) {
            $this->aCurrency(code: $currency, rate: 1);
        }
        $this->forgetWhatWasRemembered();
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    /** @return array<string, array{string, string, string}> */
    public static function marketsAndModes(): array
    {
        $cases = [];
        foreach (['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD', 'QA' => 'QAR', 'BH' => 'BHD', 'OM' => 'OMR'] as $market => $currency) {
            foreach ([GatewayCapabilityRegistry::OFF, GatewayCapabilityRegistry::ENFORCE] as $mode) {
                $cases["{$market}, confirmations {$mode}"] = [$market, $currency, $mode];
            }
        }

        return $cases;
    }

    #[DataProvider('marketsAndModes')]
    public function test_the_gateways_a_market_shows_are_the_ones_a_payment_starts_with(string $market, string $currency, string $mode): void
    {
        config([
            'gcc.payments.capabilities.mode' => $mode,
            "gcc.payments.capabilities.gateways.paytabs.{$market}" => ['confirmed' => true, 'provider' => 'A person at PayTabs', 'confirmed_on' => '2026-11-01', 'currencies' => [$currency]],
        ]);
        $gateways = array_values(array_diff(array_keys(GatewayAccountSecrets::NEEDED_FOR_A_PAYMENT), ['tabby', 'tamara']));
        $gateways = [...$gateways, 'paymera', 'mtn_cash'];

        $this->inStorefront($market, function () use ($gateways, $currency, $market): void {
            $shown = app(MethodsThisMarketCanCollectWith::class)
                ->keep(collect($gateways)->map(static fn (string $gateway): object => (object) ['key_name' => $gateway]))
                ->pluck('key_name')->all();
            $taken = array_values(array_filter($gateways, fn (string $gateway): bool => $this->isTaken($market, $gateway, $currency)));

            $this->assertSame($taken, $shown);
        });
    }

    public function test_every_page_that_shows_gateways_asks_the_one_service(): void
    {
        $asks = $everything = [];
        foreach (File::allFiles(app_path()) as $file) {
            $name = 'app/' . str_replace('\\', '/', $file->getRelativePathname());
            $code = implode('', array_map(
                static fn (array|string $token): string => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
                token_get_all($file->getContents()),
            ));
            if (preg_match('~(?<!function )\bpayment_gateways\(\)~', $code) !== 1 || in_array($name, self::SHOW_NOTHING, true)) {
                continue;
            }
            preg_match('~(?:MethodsThisMarketCanCollectWith::class\)|\$this->collectable)->keep\(~', $code) === 1 ? $asks[] = $name : $everything[] = $name;
        }

        $this->assertNotSame([], $asks);
        $this->assertEqualsCanonicalizing(self::SHOW_EVERYTHING, $everything, 'a page shows a customer gateways without asking what the market can collect with');
    }

    public function test_an_older_spelling_is_taken_wherever_its_gateway_is(): void
    {
        foreach (PaymentGatewayCatalog::ALIASES as $alias => $gateway) {
            $this->assertSame(
                $this->inStorefront('SA', fn (): bool => $this->isTaken('SA', $gateway, 'SAR')),
                $this->inStorefront('SA', fn (): bool => $this->isTaken('SA', $alias, 'SAR')),
            );
        }
    }

    private function isTaken(string $market, string $gateway, string $currency): bool
    {
        try {
            $this->aPaymentStartedIn(country: $market, currency: $currency, amount: 10, gateway: $gateway);

            return true;
        } catch (GatewayNotConfirmedForMarketException|StorefrontPaymentNotSupportedException) {
            return false;
        }
    }
}
