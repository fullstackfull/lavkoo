<?php

namespace Tests\Feature\PaymentEngine\Iraq\Wayl;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Iraq\Wayl\WaylConnector;
use App\Services\Payments\Iraq\Wayl\WaylPaidWith;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\FakeConnector;

/** Against a simulator alone. */
final class APaymentThroughWaylTest extends WaylTestCase
{
    public function test_twenty_five_thousand_dinars_are_asked_for_as_they_are_and_settle_by_the_answer_of_wayl(): void
    {
        Carbon::setTestNow('2027-01-01T10:00:00Z');
        $attempt = $this->aPayment();
        $page = $this->opensThePage($attempt)->assertRedirect()->headers->get('Location');
        $asked = $this->provider->lastBodyOf('POST links');

        $this->assertStringStartsWith('https://checkout.thewayl.com/pay/', $page);
        $this->assertSame(['api.thewayl.com', 'key-W-1'], [$this->provider->asked[0]['host'], $this->provider->asked[0]['key']]);
        $this->assertSame(
            ['test', $attempt->id, 25000, 'IQD', '30m', true, 'signs-with-W-1'],
            array_map(static fn (string $name): mixed => $asked[$name], ['env', 'referenceId', 'total', 'currency', 'linkExpiresIn', 'apiAddressOptional', 'webhookSecret']),
        );
        $this->assertSame([[25000, 'increase']], array_map(static fn (array $line): array => [$line['amount'], $line['type']], $asked['lineItem']));
        $this->assertStringContainsString($this->account->webhook_path_token, $asked['webhookUrl']);
        $this->assertSame([], array_diff(array_keys($asked), ['env', 'referenceId', 'total', 'currency', 'lineItem', 'redirectionUrl', 'linkExpiresIn', 'apiAddressOptional', 'webhookUrl', 'webhookSecret']));

        $reference = $this->provider->pay($attempt->id);
        $this->comesBack($attempt)->assertRedirectContains('payment-success');
        $this->assertSettledOnce($attempt, $reference);
    }

    public function test_the_way_is_empty_until_wayl_says_it_and_stands_beside_the_gateway(): void
    {
        $attempt = $this->started($this->aPayment());
        $this->assertArrayNotHasKey(WaylPaidWith::SAID, $attempt->kept);

        $this->provider->pay($attempt->id, with: 'ZainCash');
        $this->comesBack($attempt);
        $row = $this->rowOf($attempt);
        $this->assertSame(['wayl', 'ZainCash', 'mobile_wallet', 'zaincash'], [$row->gateway, $row->kept[WaylPaidWith::SAID], $row->kept['paid_way'], $row->kept['paid_programme']]);
        $this->assertSame([WaylPaidWith::SAID => 'SomeNewBank'], WaylPaidWith::of(said: 'SomeNewBank'));
    }

    public function test_money_of_fib_inside_wayl_is_of_wayl_in_payment_settlement_and_refund(): void
    {
        $direct = $this->alsoOffersAnother();
        $paid = $this->paid(with: 'FIB');
        $refund = $this->giveBack($paid, '25000', 'one');

        $this->assertSame([$this->account->id, 'wayl', 'FIB'], [$this->rowOf($paid)->account_id, $paid->route->gateway, $paid->kept[WaylPaidWith::SAID]]);
        $this->assertSame(0, PaymentAttempt::query()->where('account_id', $direct->id)->count());
        $this->assertSame(1, PaymentAttempt::query()->count());
        foreach (['start', 'read', 'refund'] as $call) {
            $this->assertSame(0, $this->another->provider->timesCalled($call));
        }
        $this->assertSame(['api.thewayl.com'], array_values(array_unique(array_column($this->provider->asked, 'host'))));
        $asked = $this->provider->lastBodyOf('POST refunds');
        $this->assertSame(['referenceId', 'reason', 'amount'], array_keys($asked));
        $this->assertStringContainsString($refund->id, $asked['reason']);
    }

    #[DataProvider('statesThatAreNotPaid')]
    public function test_what_is_not_complete_is_not_paid(string $status, PaymentState $state): void
    {
        $attempt = $this->started($this->aPayment());
        $this->provider->change($attempt->id, ['status' => $status]);
        $this->isTold($this->provider->notification($attempt->id))->assertOk();
        $this->comesBack($attempt);

        $this->assertStands($state, $attempt);
    }

    public static function statesThatAreNotPaid(): array
    {
        return [
            'Created' => ['Created', PaymentState::WAITING],
            'Pending' => ['Pending', PaymentState::WAITING],
            'Processing' => ['Processing', PaymentState::AUTHORISED],
            'Rejected' => ['Rejected', PaymentState::FAILED],
            'Cancelled' => ['Cancelled', PaymentState::CANCELLED],
            'Delivered without a completion' => ['Delivered', PaymentState::IN_REVIEW],
            'Returned' => ['Returned', PaymentState::IN_REVIEW],
            'a word nobody documented' => ['OnTheMoon', PaymentState::WAITING],
        ];
    }

    public function test_a_change_of_delivery_is_not_a_second_collection(): void
    {
        $paid = $this->paid();
        foreach (['Delivered', 'Returned', 'Processing', 'Complete'] as $status) {
            $this->provider->change($paid->id, ['status' => $status]);
            $this->isTold($this->provider->notification($paid->id))->assertOk();
            $this->assertSettledOnce($paid, $paid->providerReference);
        }

        $late = $this->started($this->aPayment());
        $reference = $this->provider->pay($late->id);
        $this->provider->change($late->id, ['status' => 'Delivered']);
        $this->comesBack($late);
        $this->assertSettledOnce($late, $reference);
    }

    public function test_the_same_notification_ten_times_and_a_late_one_settle_once(): void
    {
        $attempt = $this->started($this->aPayment());
        $early = $this->provider->notification($attempt->id);
        $reference = $this->provider->pay($attempt->id);
        $paid = $this->provider->notification($attempt->id);
        for ($time = 1; $time <= 10; $time++) {
            $this->isTold($paid)->assertOk();
        }
        Carbon::setTestNow(now()->addDays(2));
        $this->isTold($early)->assertOk();
        $this->isTold($paid)->assertOk();

        $this->assertSettledOnce($attempt, $reference);
    }

    public function test_a_notification_alone_is_not_money(): void
    {
        $attempt = $this->started($this->aPayment());
        $this->isTold($this->provider->notification($attempt->id, as: ['paymentStatus' => 'Complete']))->assertOk();

        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_a_forged_notification_is_refused_and_nothing_is_asked(): void
    {
        $attempt = $this->started($this->aPayment());
        $this->provider->pay($attempt->id);
        [$body, $signature] = $this->provider->notification($attempt->id);
        $asked = count($this->provider->asked);

        foreach ([
            [$body, hash_hmac('sha256', $body, 'a-guess-of-a-secret')],
            [$body, ''],
            [$body, substr($signature, 0, 63)],
            // The same content written anew is another body.
            [json_encode(json_decode($body, true), JSON_PRETTY_PRINT), $signature],
            [str_replace('25000', '1000', $body), $signature],
        ] as $forged) {
            $this->isTold($forged)->assertUnauthorized();
        }
        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertCount($asked, $this->provider->asked);
    }

    public function test_a_notification_of_another_account_changes_nothing_at_this_one(): void
    {
        $there = $this->aShopOnAPage(gateway: WaylConnector::KEY, merchant: 'W-2', secrets: $this->keysOf(merchant: 'W-2'), market: 'KW');
        $here = $this->started($this->aPayment());
        $other = $this->started($this->aPayment(market: 'KW'));
        $reference = $this->provider->pay($other->id);
        $notification = $this->provider->notification($other->id);

        $this->isTold($notification)->assertUnauthorized();
        // Signed by the other merchant about a payment of this one.
        $this->provider->pay($here->id);
        $this->isTold($this->provider->notification($here->id, signedWith: 'signs-with-W-2'), at: $there)->assertOk();
        $this->assertStands(PaymentState::WAITING, $here);
        $this->isTold($notification, at: $there)->assertOk();
        $this->assertSettledOnce($other, $reference);
    }

    public function test_an_account_of_the_other_environment_is_never_asked_about_this_payment(): void
    {
        $attempt = $this->started($this->aPayment());
        $asked = count($this->provider->asked);
        $live = new AccountInUse(id: $this->account->id, gateway: 'wayl', environment: 'live', region: null, externalMerchant: 'W-1', credentials: $this->keysOf('W-1', env: 'live'));
        $connector = app(WaylConnector::class);

        $this->assertSame([PaymentState::UNKNOWN, 'another_environment'], [$connector->read(account: $live, attempt: $attempt)->state, $connector->read(account: $live, attempt: $attempt)->said]);
        $this->assertSame('not_sent_another_environment', $connector->start(account: $live, attempt: $attempt, returnTo: 'https://shop.test/back', notifyAt: '')->said);
        $this->assertCount($asked, $this->provider->asked);
    }

    /** @param array<string, string> $as */
    #[DataProvider('whatIsNotWhatWasAskedFor')]
    public function test_another_amount_currency_or_link_waits_for_a_person(array $as, AttemptRaised $raised): void
    {
        $attempt = $this->started($this->aPayment());
        $this->provider->pay($attempt->id);
        $this->provider->change($attempt->id, $as);
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::IN_REVIEW, $attempt);
        $this->assertSame($raised, $this->rowOf($attempt)->raised);
    }

    public static function whatIsNotWhatWasAskedFor(): array
    {
        return [
            'less' => [['total' => '24000'], AttemptRaised::ANOTHER_AMOUNT],
            'a thousand times more' => [['total' => '25000000'], AttemptRaised::ANOTHER_AMOUNT],
            'an amount nobody can read' => [['total' => '25,000'], AttemptRaised::AMOUNT_NOT_TOLD],
            'dollars' => [['currency' => 'USD'], AttemptRaised::ANOTHER_CURRENCY],
            'another link' => [['id' => 'LINK-9'], AttemptRaised::ANOTHER_REFERENCE],
        ];
    }

    public function test_an_order_whose_answer_was_lost_is_undecided_and_no_other_gateway_opens(): void
    {
        $this->alsoOffersAnother();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $this->provider->loseTheAnswerTo('POST links');
        $attempt = $this->started($this->aPayment(order: $order));
        $this->assertStands(PaymentState::UNKNOWN, $attempt);

        $this->provider->loseTheAnswerTo('GET links/*');
        $this->assertNothingOpensFor($order, FakeConnector::KEY, 25000);

        $reference = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($attempt->id))->assertOk();
        $this->assertSettledOnce($attempt, $reference);
    }

    public function test_money_wayl_still_works_on_holds_every_other_gateway_back(): void
    {
        $this->alsoOffersAnother();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $attempt = $this->started($this->aPayment(order: $order));
        $this->provider->change($attempt->id, ['status' => 'Processing']);

        $this->assertNothingOpensFor($order, FakeConnector::KEY, 25000);
        $this->assertSame(0, $this->provider->timesAsked('POST links/*/invalidate'));
    }

    public function test_who_goes_over_to_another_gateway_has_the_link_ended_first(): void
    {
        $this->alsoOffersAnother();
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $attempt = $this->started($this->aPayment(order: $order));
        $this->assertSame(ShownToPay::LINK, $attempt->shown->as);

        $this->provider->ends = false;
        $this->assertNothingOpensFor($order, FakeConnector::KEY, 25000);

        $this->provider->ends = true;
        $other = $this->anAttempt(market: 'IQ', currency: 'IQD', amount: 25000, order: $order);
        $this->assertStands(PaymentState::CANCELLED, $attempt);
        $this->assertSame(FakeConnector::KEY, $other->route->gateway);
    }

    public function test_opened_twice_at_once_and_asked_for_again_makes_one_link(): void
    {
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $attempt = $this->aPayment(order: $order);
        $this->provider->meanwhile = fn () => $this->opensThePage($attempt);
        $page = $this->opensThePage($attempt)->headers->get('Location');

        $again = $this->inStorefront('IQ', fn (): string => app(StartsAPayment::class)->begin(payment: $this->aPaymentFor(currency: 'IQD', amount: 25000, order: $order, gateway: 'wayl')));
        $this->get($again)->assertRedirect($page);
        $this->assertSame(1, $this->provider->timesAsked('POST links'));
    }

    public function test_what_wayl_declines_failed(): void
    {
        $attempt = $this->aPayment();
        $this->provider->links[$attempt->id] = ['key' => 'of-somebody-else'];

        $this->assertStands(PaymentState::FAILED, $this->started($attempt));
        $this->assertSame('link_http_400', $this->saidLast($attempt));
    }

    public function test_a_page_that_is_not_of_wayl_is_not_opened(): void
    {
        foreach (['https://checkout.thewayl.com.example.test/pay/1', 'http://checkout.thewayl.com/pay/1', 'https://checkout.thewayl.com:8443/pay/1', 'https://checkout.thewayl.com@example.test/1', 'https://example.test/pay/1'] as $page) {
            $this->provider->pageAt = $page;
            $attempt = $this->aPayment();
            $this->assertNull($this->opensThePage($attempt)->headers->get('Location'), $page);
            $this->assertStands(PaymentState::UNKNOWN, $attempt);
        }
    }

    #[DataProvider('amountsWaylDoesNotTake')]
    public function test_an_amount_wayl_does_not_take_is_refused_before_a_call_and_is_not_rounded(float $amount, ExclusionReason $why): void
    {
        try {
            $this->aPayment(amount: $amount);
            $this->fail('An amount was taken that Wayl cannot be told.');
        } catch (PaymentWayNotOfferedException $refused) {
            $this->assertSame($why, $refused->reason);
        }
        $this->assertSame([], $this->provider->asked);
    }

    public static function amountsWaylDoesNotTake(): array
    {
        return ['half a dinar' => [25000.5, ExclusionReason::AMOUNT_NOT_EXACT], 'less than it takes' => [999, ExclusionReason::AMOUNT_BELOW]];
    }

    /** Its page could show other ways beside the one that was asked for. */
    public function test_one_way_alone_is_never_promised_through_wayl(): void
    {
        $this->assertSame([PaymentMethodKind::HOSTED_PAGE], app(WaylConnector::class)->describe()->methods);
        $payment = $this->aPaymentFor(currency: 'IQD', amount: 25000, gateway: 'wayl');
        $payment->additional_data = json_encode([StartsAPayment::WAY => ['kind' => PaymentMethodKind::CARD->value]]);

        try {
            $this->inStorefront('IQ', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));
            $this->fail('A card alone was promised on a page that cannot be limited.');
        } catch (PaymentWayNotOfferedException $refused) {
            $this->assertSame(ExclusionReason::METHOD, $refused->reason);
        }
        $this->assertSame([], $this->provider->asked);
    }

    public function test_the_check_proves_the_key_and_makes_nothing(): void
    {
        $check = fn (array $instead) => app(WaylConnector::class)->check(account: new AccountInUse(
            id: 1, gateway: 'wayl', environment: 'test', region: null, externalMerchant: null, credentials: [...$this->keysOf('W-1'), ...$instead],
        ));

        $this->assertSame([true, true], [$check([])->asked, $check([])->passed]);
        $this->assertSame([true, false, 'wayl_check_key_refused'], array_values(array_slice((array) $check(['api_key' => 'wrong']), 0, 3)));
        $this->assertSame([false, false, 'wayl_check_notification_secret_missing'], array_values(array_slice((array) $check(['webhook_secret' => 'short']), 0, 3)));
        $this->assertSame([], $this->provider->links);
    }
}
