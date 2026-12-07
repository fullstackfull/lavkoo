<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplAmountRange;
use App\Services\Payments\Bnpl\BnplAuthorisation;
use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplSettlement;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Support\Str;
use Tests\Support\BuildsBnplSchema;
use Tests\TestCase;

/**
 * Buy-now-pay-later ships CLOSED, and this is what says so (D2-09).
 *
 * The platform half of D2-09 is built -- the state model, the attempt ledger, the per-operation idempotency, the
 * amount-range half of eligibility and the order release. None of it may offer, take or move anything as the
 * repository stands, and that claim needs a test rather than a paragraph, because it is the claim that makes building
 * the rest of it safe before the owner has answered Q-09 and Q-33.
 *
 * Five independent closures, each on its own:
 *
 *  1. the switch ships `off`;
 *  2. no gateway is offered, for any market, currency or amount, with the switch off;
 *  3. **and none is offered with the switch ON either**, because no capability cell is confirmed and no amount range
 *     is recorded. This is the one that matters: turning the switch on is not a way to start selling instalments;
 *  4. no operation may be performed with the switch off -- capture, cancel and refund each refuse;
 *  5. no buy-now-pay-later gateway is in the payment catalogue, so no checkout, app or admin screen can offer one.
 *
 * **No adapter exists.** `BnplProvider` is implemented by nothing in `app/`, which case 6 asserts by reading the
 * directory: an adapter is written against a provider's own documentation once the owner has answered which provider
 * it is, and until then an implementation appearing here would be a guessed contract taking real money.
 */
class BnplShipsClosedTest extends TestCase
{
    use BuildsBnplSchema;

    private const AMOUNTS = ['0.001', '1.000', '99.999', '500.000', '200000.000'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();
    }

    private function eligibility(): BnplEligibility
    {
        return app(BnplEligibility::class);
    }

    public function test_the_switch_ships_off(): void
    {
        $this->assertSame(BnplMode::OFF, app(BnplMode::class)->mode());
        $this->assertFalse(app(BnplMode::class)->isOn());
        $this->assertSame([], config('gcc.payments.bnpl.amount_ranges'), 'and no amount range is recorded');
    }

    public function test_nothing_is_offered_with_the_switch_off(): void
    {
        foreach (app(BnplMode::class)->gateways() as $gateway) {
            foreach (GatewayCapabilityRegistry::MARKETS as $market) {
                foreach (self::AMOUNTS as $amount) {
                    $this->assertFalse(
                        $this->eligibility()->offers($gateway, $market, 'SAR', $amount),
                        $gateway . ' must not be offered in ' . $market . ' at ' . $amount,
                    );
                    $this->assertSame(
                        BnplEligibility::NOT_SWITCHED_ON,
                        $this->eligibility()->refusalFor($gateway, $market, 'SAR', $amount),
                    );
                }
            }
        }
    }

    public function test_nothing_is_offered_with_the_switch_on_either_because_nothing_is_confirmed_or_ranged(): void
    {
        config([
            'gcc.payments.bnpl.mode' => BnplMode::PREPARED,
            'gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE,
        ]);

        $gateways = app(BnplMode::class)->gateways();
        $this->assertNotEmpty($gateways, 'tabby and tamara are listed, so this test is reading something');

        foreach ($gateways as $gateway) {
            foreach (GatewayCapabilityRegistry::MARKETS as $market) {
                foreach (['SAR', 'AED', 'KWD', 'QAR', 'BHD', 'OMR'] as $currency) {
                    foreach (self::AMOUNTS as $amount) {
                        $this->assertFalse(
                            $this->eligibility()->offers($gateway, $market, $currency, $amount),
                            'turning the switch on must not start offering ' . $gateway . ' in ' . $market,
                        );
                        $this->assertSame(
                            GatewayCapabilityRegistry::NOT_CONFIRMED,
                            $this->eligibility()->refusalFor($gateway, $market, $currency, $amount),
                            'and the reason named is the provider confirmation nobody has obtained',
                        );
                    }
                }
            }
        }
    }

    public function test_a_confirmed_cell_with_no_recorded_range_is_still_not_offered(): void
    {
        // The state an operator reaches the day the provider's written confirmation arrives and its LIMITS have not
        // been written down yet. An absent range read as "any amount" would offer instalments on every order here.
        config([
            'gcc.payments.bnpl.mode' => BnplMode::PREPARED,
            'gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE,
            'gcc.payments.capabilities.gateways.tabby.SA' => [
                'confirmed' => true,
                'provider' => 'a provider who confirmed in writing',
                'confirmed_on' => '2026-11-01',
                'currencies' => ['SAR'],
                'methods' => ['bnpl'],
            ],
        ]);

        $this->assertFalse($this->eligibility()->offers('tabby', 'SA', 'SAR', '500.00'));
        $this->assertSame(
            BnplAmountRange::NO_RANGE,
            $this->eligibility()->refusalFor('tabby', 'SA', 'SAR', '500.00'),
            'the limits are a thing somebody has to obtain, exactly as the confirmation is',
        );
    }

    public function test_no_operation_can_be_performed_with_the_switch_off(): void
    {
        $attempt = BnplPaymentAttempt::query()->create([
            'provider' => 'tabby',
            'payment_request_id' => (string) Str::uuid(),
            'external_identifier' => 'ext-closed',
            'provider_reference' => 'prov-closed',
            'storefront_country' => 'SA',
            'requested_amount' => '100.00',
            'requested_currency' => 'SAR',
            'authorised_amount' => '100.00',
            'authorised_currency' => 'SAR',
            'status' => AttemptStatus::Authorised->value,
            'mode' => 'test',
        ]);
        $provider = new ABnplProviderDouble();
        $settlement = app(BnplSettlement::class);

        foreach ([
            'capture' => fn (): BnplOperationResult => $settlement->capture($attempt, $provider, '10.00', 'k'),
            'cancel' => fn (): BnplOperationResult => $settlement->cancel($attempt, $provider, 'k'),
            'refund' => fn (): BnplOperationResult => $settlement->refund($attempt, $provider, '10.00', 'k'),
        ] as $name => $ask) {
            $result = $ask();
            $this->assertFalse($result->moved, $name . ' must move nothing while the switch is off');
            $this->assertSame(BnplOperationResult::NOT_SWITCHED_ON, $result->refusal);
        }

        $this->assertSame(0, $attempt->refresh()->operations()->count(), 'and nothing is recorded');
        $this->assertSame(0, count($provider->calls), 'and the provider is never called');
    }

    public function test_no_order_is_released_with_the_switch_off(): void
    {
        $attempt = BnplPaymentAttempt::query()->create([
            'provider' => 'tabby',
            'payment_request_id' => (string) Str::uuid(),
            'external_identifier' => 'ext-closed-2',
            'provider_reference' => 'prov-closed-2',
            'requested_amount' => '100.00',
            'requested_currency' => 'SAR',
            'status' => AttemptStatus::Authorised->value,
            'mode' => 'test',
        ]);

        $claim = app(BnplAuthorisation::class)->claimRelease($attempt);

        $this->assertFalse($claim['claimed']);
        $this->assertSame(BnplOperationResult::NOT_SWITCHED_ON, $claim['reason']);
        $this->assertNull($attempt->refresh()->released_at);
    }

    public function test_no_bnpl_gateway_is_in_the_payment_catalogue(): void
    {
        // The same two readings `BnplIsListedUnconfirmedTest` uses: the declared defaults and every registered start
        // route. A gateway in either could be reached.
        $catalogue = array_map('strtolower', array_merge(
            PaymentGatewayCatalog::defaultKeys(),
            array_keys(PaymentGatewayCatalog::startRoutes()),
        ));

        foreach (app(BnplMode::class)->gateways() as $gateway) {
            $this->assertNotContains(
                $gateway,
                $catalogue,
                $gateway . ' is in the payment catalogue, so a checkout screen could offer it',
            );
        }
    }

    public function test_nothing_in_the_application_implements_the_provider_interface(): void
    {
        $implementations = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'))) as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match('/\bimplements\b[^{]*\bBnplProvider\b/', $source) === 1) {
                $implementations[] = $file->getPathname();
            }
        }

        $this->assertSame(
            [],
            $implementations,
            'an adapter is written against a provider\'s own documentation after the owner answers Q-09, not guessed before it: ' . implode(', ', $implementations),
        );
        $this->assertTrue(interface_exists(BnplProvider::class), 'the seam itself is there, which is what let the half above it be built');
    }
}
