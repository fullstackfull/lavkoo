<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Kashier\KashierWay;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/** Cards, Apple Pay, banks, lenders and links: one page of Kashier for one payment, held to what was chosen. Against a simulator alone. */
final class APaymentOnThePageOfKashierTest extends KashierTestCase
{
    public function test_a_card_is_paid_on_a_page_made_for_this_payment_and_nothing_of_the_customer_is_sent(): void
    {
        Carbon::setTestNow('2027-01-01T10:00:00Z');
        $attempt = $this->aKashierAttempt(PaymentMethodKind::CARD);
        $page = $this->opensThePage($attempt)->assertRedirect()->headers->get('Location');
        $asked = $this->provider->asked[0];

        Http::assertSentCount(count($this->provider->asked));
        $this->assertStringStartsWith('https://payments.kashier.io/sessions/', $page);
        $this->assertSame(
            ['test-api.kashier.io', '/v3/payment/sessions', 'ksk_test_MID-1-1', 'payment-key-of-MID-1-1'],
            [$asked['host'], $asked['path'], $asked['headers']['authorization'], $asked['headers']['api-key']],
        );
        $this->assertSame(
            ['MID-1-1', $attempt->id, '125.5', 'EGP', 'card', '2027-01-01T10:30:00Z', true, false, ['reference' => $attempt->paymentRequestId]],
            array_map(static fn (string $name): mixed => $asked['body'][$name], ['merchantId', 'order', 'amount', 'currency', 'allowedMethods', 'expireAt', 'enable3DS', 'retrieveSavedCard', 'customer']),
        );
        foreach (['Mona', 'mona@', '1001234567'] as $personal) {
            $this->assertStringNotContainsString($personal, json_encode($asked));
        }

        $paid = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->comesBack($attempt)->assertRedirectContains('payment-success');
        $this->assertSettledOnce($attempt, $paid);
    }

    public function test_coming_back_is_not_paying_and_a_declined_try_leaves_the_page_open_for_the_next(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD));
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::WAITING, $attempt);

        $declined = $this->provider->decline($attempt->id);
        $this->isTold($this->provider->notification($declined))->assertOk();
        $this->assertStands(PaymentState::WAITING, $attempt);

        $paid = $this->provider->pay($attempt->id);
        $this->assertNotSame($declined, $paid);
        // The older refusal arrives after the money.
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->isTold($this->provider->notification($declined))->assertOk();
        $this->assertSettledOnce($attempt, $paid);
    }

    public function test_a_page_that_ended_is_ended_and_a_page_that_only_says_it_was_paid_is_not_money(): void
    {
        $ended = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD));
        $this->provider->sessionOf($ended->id, 'EXPIRED');
        $this->comesBack($ended);
        $this->assertStands(PaymentState::EXPIRED, $ended);

        $said = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD));
        $this->provider->sessionOf($said->id, 'PAID');
        $this->comesBack($said);
        $this->assertFalse($this->rowOf($said)->state->isMoneyTaken());

        $paid = $this->provider->pay($ended->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($ended, $paid);
    }

    public function test_a_page_whose_address_was_lost_reached_nobody_and_the_customer_begins_again(): void
    {
        $order = $this->anOrderOf('EG', $this->account->legal_entity_id, 125.50);
        $this->provider->loseTheAnswerTo('POST api/v3/payment/sessions');
        $first = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD, order: $order));
        $this->assertStands(PaymentState::UNKNOWN, $first);
        $this->comesBack($first);
        $this->assertStands(PaymentState::FAILED, $first);

        $second = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD, order: $order));
        $paid = $this->provider->pay($second->id);
        $this->comesBack($second);
        $this->assertSettledOnce($second, $paid);
    }

    public function test_two_orders_paid_on_one_page_wait_for_a_person(): void
    {
        $attempt = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD));
        $this->provider->pay($attempt->id);
        $this->provider->pay($attempt->id);
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::IN_REVIEW, $attempt);
        $this->assertSame(AttemptRaised::IN_REVIEW_AT_THE_GATEWAY, $this->rowOf($attempt)->raised);
    }

    /** @param array{0: PaymentMethodKind, 1?: string} $way */
    #[DataProvider('whatThePageIsHeldTo')]
    public function test_the_page_shows_what_was_chosen_and_nothing_else(array $way, string $allowed): void
    {
        $this->aShopWithKashier(instead: ['lender_names' => 'forsa=forsa-eg, mogo=mogo'], merchant: 'MID-3-3', market: 'KW');
        $attempt = $this->started($this->aKashierAttempt(new ChosenWay(kind: $way[0], programme: $way[1] ?? null), market: 'KW'));

        $this->assertSame($allowed, $this->provider->asked[0]['body']['allowedMethods']);
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public static function whatThePageIsHeldTo(): array
    {
        return [
            'a card' => [[PaymentMethodKind::CARD], 'card'],
            'Apple Pay' => [[PaymentMethodKind::APPLE_PAY], 'apple_pay'],
            'an open choice, which is cards' => [[PaymentMethodKind::HOSTED_PAGE], 'card'],
            'a wallet without a number' => [[PaymentMethodKind::MOBILE_WALLET], 'wallet'],
            'one bank' => [[PaymentMethodKind::BANK_INSTALMENTS, 'qnb'], 'bank_installments[qnb]'],
            'valU' => [[PaymentMethodKind::PAY_LATER, 'valu'], 'bnpl[valu]'],
            'a lender the contract names' => [[PaymentMethodKind::PAY_LATER, 'forsa'], 'bnpl[forsa-eg]'],
        ];
    }

    #[DataProvider('whatCannotBePromised')]
    public function test_what_the_page_cannot_be_held_to_is_refused_before_a_call(ChosenWay $way, string $why): void
    {
        $attempt = $this->started($this->aKashierAttempt($way));

        $this->assertStands(PaymentState::FAILED, $attempt);
        $this->assertSame('not_sent_' . $why, $this->saidLast($attempt));
        $this->assertSame([], $this->provider->asked);
    }

    public static function whatCannotBePromised(): array
    {
        return [
            'a lender nobody named' => [new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'forsa'), 'lender_name_is_not_known'],
            'a lender without a document' => [new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'erada'), 'lender_name_is_not_known'],
            'the code of another network' => [new ChosenWay(kind: PaymentMethodKind::PAY_CODE, programme: 'fawry'), 'network_is_not_carried'],
        ];
    }

    #[DataProvider('plans')]
    public function test_no_plan_is_taken_by_the_engine_or_by_the_connector(ChosenWay $way): void
    {
        try {
            $this->aKashierAttempt($way);
            $this->fail('A plan was taken that the page cannot be held to.');
        } catch (PaymentWayNotOfferedException) {
            $this->assertSame([], $this->provider->asked);
        }

        $account = new AccountInUse(id: 1, gateway: 'kashier', environment: 'test', region: null, externalMerchant: null, credentials: []);
        $this->assertSame('plan_cannot_be_held_on_the_page', KashierWay::of(way: $way, account: $account, currency: 'EGP', namesAWallet: false));
    }

    public static function plans(): array
    {
        return [
            'of a bank' => [new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS, programme: 'qnb', plan: '77')],
            'of a lender' => [new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu', plan: '12')],
        ];
    }

    public function test_a_link_lasts_longer_says_until_when_and_is_the_same_when_it_is_asked_for_again(): void
    {
        Carbon::setTestNow('2027-01-01T10:00:00Z');
        $attempt = $this->aKashierAttempt(PaymentMethodKind::CARD);
        PaymentAttempt::query()->whereKey($attempt->id)->update(['channel' => PaymentChannel::PAY_LINK->value]);
        $attempt = $this->started($attempt);
        $shown = $attempt->shown;

        $this->assertSame([ShownToPay::LINK, '2027-01-02T10:00:00Z'], [$shown->as, $shown->endsAt]);
        $this->assertStringStartsWith('https://payments.kashier.io/sessions/', $shown->text);
        $this->opensThePage($attempt);
        $this->assertCount(1, $this->provider->sessions);
        $this->assertEquals($shown, $this->rowOf($attempt)->toAttempt()->shown);

        $paid = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($paid))->assertOk();
        $this->assertSettledOnce($attempt, $paid);
    }

    public function test_a_payment_is_read_by_the_account_it_was_made_with(): void
    {
        $there = $this->aShopWithKashier(merchant: 'MID-4-4', market: 'KW');
        $here = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD));
        $other = $this->started($this->aKashierAttempt(PaymentMethodKind::CARD, market: 'KW'));

        $this->assertSame(['MID-1-1', 'MID-4-4'], array_column($this->provider->sessions, 'merchant'));
        $paid = $this->provider->pay($other->id);
        $this->isTold($this->provider->notification($paid), at: $this->account)->assertUnauthorized();
        $this->comesBack($here);
        $this->isTold($this->provider->notification($paid), at: $there)->assertOk();

        $this->assertStands(PaymentState::WAITING, $here);
        $this->assertSettledOnce($other, $paid);
    }
}
