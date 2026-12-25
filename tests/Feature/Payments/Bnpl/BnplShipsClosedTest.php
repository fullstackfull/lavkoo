<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Services\Payments\Bnpl\BnplAdapters;
use App\Services\Payments\Bnpl\BnplAmountRange;
use App\Services\Payments\Bnpl\BnplAuthorisation;
use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOffer;
use App\Services\Payments\Bnpl\BnplOperationResult;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\Bnpl\BnplReconciliation;
use App\Services\Payments\Bnpl\BnplSettlement;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use App\Services\Payments\GatewayCapabilityRegistry;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Payments\PaymentGatewayMode;
use App\Services\Payments\ThreeDecimalGateways;
use App\Traits\PaymentGatewayTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\Support\DrivesABnplPayment;
use Tests\TestCase;

/**
 * Buy-now-pay-later ships CLOSED, and this is what says so (D2-09).
 *
 * The platform half of D2-09 is built -- the state model, the attempt ledger, the per-operation idempotency, the
 * amount-range half of eligibility and the order release. None of it may offer, take or move anything as the
 * repository stands, and that claim needs a test rather than a paragraph, because it is the claim that makes it safe
 * to build before any company has signed with a provider.
 *
 * Eight independent closures, each on its own:
 *
 *  1. the switch ships `off`;
 *  2. no gateway is offered, for any market, currency or amount, with the switch off;
 *  3. **and none is offered with the switch ON either**, because no company has an account with a provider, no capability
 *     cell is confirmed and no amount range is recorded. This is the one that matters: turning the switch on is not a way
 *     to start selling instalments;
 *  4. no operation may be performed with the switch off -- capture, cancel and refund each refuse;
 *  5. no buy-now-pay-later gateway is in the payment catalogue, so no checkout, app or admin screen can offer one;
 *  6. **and none joins it with an adapter bound, an account active and a provider's terms recorded**, while the switch
 *     is off: the readers every payment goes through answer about it as about a gateway nobody ever heard of, and ask
 *     the database nothing on the way;
 *  7. an order that was paid this way is, with the switch off, an order like any other: its page says nothing more, and
 *     neither its cancellation nor its refund is anything this has a part in, and it changes its status as any other does;
 *  8. nobody is asked again about a promise that was made while it was on, whatever its provider would say.
 *
 * What is not asked here is asked where it lives. The checkout itself, page and both starts, and the two addresses a
 * customer is sent to: {@see BnplShipsClosedAtTheCheckoutTest}. The provider's notification address:
 * {@see TheNotificationAddressBelievesNothingItIsToldTest::test_it_is_closed_as_it_ships_and_looks_nothing_up()}. The
 * sweep: {@see WhatNeverCameBackIsAskedAboutTest::test_with_the_mode_off_it_is_not_scheduled_and_asks_reads_and_writes_nothing()}.
 * The operator's three addresses:
 * {@see AnOperatorMovesTheMoneyOfAnOrderPaidLaterTest::test_an_order_that_was_not_paid_later_has_none_of_these_addresses()}, and the
 * whole order page: {@see APayLaterOrderFromCheckoutToRefundTest::test_with_the_mode_off_the_page_of_such_an_order_is_the_page_of_any_other()}.
 *
 * **Two adapters exist, and neither opens anything.** The last case reads the directory: the application speaks to Tabby
 * and to Tamara and to nobody else, each under the name its gateway has in the register, and every closure above holds
 * with both of them bound.
 */
class BnplShipsClosedTest extends TestCase
{
    use DrivesABnplPayment;
    use PaymentGatewayTrait;

    private const AMOUNTS = ['0.001', '1.000', '99.999', '500.000', '200000.000'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();
    }

    protected function tearDown(): void
    {
        $this->dropTheAccountsWithTheProvider();

        parent::tearDown();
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

    public function test_nothing_is_offered_with_the_switch_on_either_because_no_company_has_an_account_and_nothing_is_confirmed(): void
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
                            BnplEligibility::NO_ACCOUNT,
                            $this->eligibility()->refusalFor($gateway, $market, $currency, $amount),
                            'and the reason named is the account no company has opened',
                        );
                    }
                }
            }
        }
    }

    public function test_an_account_that_is_on_is_not_offered_before_its_provider_has_confirmed_anything(): void
    {
        $this->buyNowPayLaterIsPrepared();
        $this->anAccountWithTheProvider('SA');

        $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $this->eligibility()->refusalFor('tabby', 'SA', 'SAR', '500.00'));
    }

    public function test_a_confirmed_cell_with_no_recorded_range_is_still_not_offered(): void
    {
        // The state an operator reaches the day the provider's written confirmation arrives and its LIMITS have not
        // been written down yet. An absent range read as "any amount" would offer instalments on every order here.
        $this->anAccountWithTheProvider('SA');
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

    /** Everything an operator and an adapter supply for a Kuwaiti storefront, and the switch left as it is. */
    private function everythingButTheSwitchIsInPlace(): void
    {
        $this->theProviderConfirmed(country: 'KW', currency: 'KWD', minimum: '0.001', maximum: '200000.000');
        $account = $this->anAccountWithTheProvider('KW', environment: 'live');
        $this->theProviderConfirmedFor($account, currency: 'KWD', minimum: '0.001', maximum: '200000.000');
        $this->aProvider();
        config([
            'gcc.payments.bnpl.environment' => 'live',
            ThreeDecimalGateways::SETTING => ['tabby', 'nobody_ever_heard_of_it'],
        ]);
    }

    /** @return array<string, mixed> what the readers every payment goes through say of one gateway */
    private function whatEveryPaymentReadsAbout(string $gateway): array
    {
        return [
            'its start page' => PaymentGatewayCatalog::startRoutes()[$gateway] ?? null,
            'its environment' => app(PaymentGatewayMode::class)->of($gateway),
            'the currencies it takes' => $this->getPaymentGatewaySupportedCurrencies(key: $gateway),
            'whether it may be handed a dinar' => app(ThreeDecimalGateways::class)->mayBeHandedAnAmountIn(gateway: $gateway, currencyCode: 'KWD'),
        ];
    }

    public function test_the_readers_of_every_payment_say_of_it_what_they_say_of_a_gateway_nobody_ever_heard_of(): void
    {
        $this->everythingButTheSwitchIsInPlace();
        $stranger = $this->whatEveryPaymentReadsAbout('nobody_ever_heard_of_it');

        $this->assertSame($stranger, $this->whatEveryPaymentReadsAbout('tabby'));

        // The same question with the switch on, so that it is the switch this test is about and not something it left out.
        $this->buyNowPayLaterIsPrepared();
        $this->assertSame($stranger, $this->whatEveryPaymentReadsAbout('nobody_ever_heard_of_it'));
        $this->assertSame([
            'its start page' => PaymentGatewayCatalog::PAY_LATER_START,
            'its environment' => 'live',
            'the currencies it takes' => ['KWD' => 'KWD'],
            'whether it may be handed a dinar' => true,
        ], $this->whatEveryPaymentReadsAbout('tabby'));
    }

    public function test_what_a_checkout_asks_about_paying_later_is_answered_without_a_statement(): void
    {
        $this->everythingButTheSwitchIsInPlace();
        $offer = app(BnplOffer::class);
        $statements = [];
        DB::listen(static function ($statement) use (&$statements): void {
            $statements[] = $statement->sql;
        });

        $this->assertTrue($offer->rowsFor(amount: 55.0)->isEmpty());
        $this->assertFalse(
            $offer->refusesToTake(gateway: 'tabby', chargedIn: 'KWD', amount: 55.0, shoppingIn: null),
            'a payment is not judged here at all, so it goes on to the answer it always had',
        );
        $this->assertFalse(app(BnplMode::class)->concerns('tabby'));
        $this->assertSame([], app(BnplMode::class)->currenciesOf('tabby'));

        $this->assertSame([], $statements);
    }

    public function test_an_order_that_was_paid_later_is_an_order_like_any_other_and_nothing_is_read_to_say_so(): void
    {
        $this->everythingButTheSwitchIsInPlace();
        $order = (new Order())->forceFill(['id' => 101, 'payment_method' => 'tabby', 'transaction_ref' => 'prov-1', 'order_status' => 'canceled']);
        $refund = (new RefundRequest())->forceFill(['id' => 7, 'order_id' => 101, 'amount' => '10']);
        $desk = app(BnplOrderDesk::class);
        $statements = [];
        DB::listen(static function ($statement) use (&$statements): void {
            $statements[] = $statement->sql;
        });

        $this->assertNull($desk->open($order));
        $this->assertNull($desk->orderWasCancelled($order));
        $this->assertNull($desk->refundWasDecided(order: $order, refund: $refund));
        $this->assertNull($desk->whyItMayNotGoOut($order));
        $this->assertSame('', trim(View::make('admin-views.order._pay-later-card', ['order' => $order])->render()));

        $this->assertSame([], $statements);
    }

    public function test_a_promise_that_was_made_while_it_was_on_is_not_asked_about(): void
    {
        $this->everythingButTheSwitchIsInPlace();
        $attempt = $this->anAuthorisedAttempt(overrides: ['expires_at' => now()->subDay(), 'updated_at' => now()->subDays(3)]);
        $provider = $this->aProvider()->willAnswerTo('read', $this->theProviderAuthorised($attempt, AttemptStatus::Expired));

        app(BnplAuthorisation::class)->askAgain($attempt, $provider);
        app(BnplReconciliation::class)->sweep();
        $abandoned = app(BnplSettlement::class)->abandon($attempt, $provider, 'k', requestedByType: 'system');

        $this->assertSame(BnplOperationResult::NOT_SWITCHED_ON, $abandoned->refusal);
        $this->assertSame([[], 'authorised', 0], [$provider->calls, $attempt->refresh()->status, $attempt->operations()->count()]);
    }

    public function test_the_application_speaks_to_two_providers_each_under_the_name_of_its_gateway(): void
    {
        $adapters = [];

        foreach (File::allFiles(app_path()) as $file) {
            if (preg_match('/\bclass (\w+) implements\b[^{]*\bBnplProvider\b/', $file->getContents(), $declared) === 1) {
                $adapters[] = $declared[1];
            }
        }
        sort($adapters);

        $this->assertSame([class_basename(TabbyProvider::class), class_basename(TamaraProvider::class)], $adapters);
        $this->assertSame([TabbyProvider::GATEWAY, TamaraProvider::GATEWAY], app(BnplAdapters::class)->registered());
        $this->assertInstanceOf(TabbyProvider::class, app(BnplAdapters::class)->for(TabbyProvider::GATEWAY));
        $this->assertInstanceOf(TamaraProvider::class, app(BnplAdapters::class)->for(TamaraProvider::GATEWAY));
    }
}
