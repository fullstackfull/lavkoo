<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\Paymob\PaymobBankPlans;
use App\Services\Payments\Local\Paymob\PaymobClient;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Local\Paymob\PaymobRegion;
use App\Services\Payments\Local\Paymob\PaymobWay;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Http;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedPaymob;
use Tests\TestCase;

/**
 * Wallets, kiosk, Apple Pay, lenders, bank instalments and links, each through the number written for it. All on a simulator: the numbers of Apple Pay and of
 * bank instalments exist only live at Paymob, so nobody has tried those with a test account.
 */
final class EveryWayOfPaymobInEgyptTest extends TestCase
{
    use PaysLocally;

    private SimulatedPaymob $paymob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->paymob = SimulatedPaymob::open();
        Http::preventStrayRequests();
        $this->paymob->merchant('501', 'https://accept.paymob.com', 'egy_sk_test_1', 'api-eg', 'hmac-eg', array_fill_keys(
            [...array_map($this->numberOf(...), PaymobWay::cases()), 900],
            ['currency' => 'EGP', 'live' => false],
        ) + [901 => ['currency' => 'USD', 'live' => false]]);
        $this->paymob->bankPlans = [$this->numberOf(PaymobWay::BANK_INSTALMENTS) => [125050 => [
            ['bank_name' => 'NBE', 'installment_plans' => [
                ['id' => 123, 'tenure' => 12, 'installment_amount' => 10421, 'interest_rate' => 0],
                ['id' => 124, 'tenure' => 6, 'installment_amount' => 22000, 'interest_rate' => '1.5', 'purchase_fees' => 500, 'convenience_fees' => 250],
            ]],
            ['bank_name' => 'CIB', 'installment_plans' => [['id' => 200, 'tenure' => 3, 'installment_amount' => 41684]]],
        ]]];
    }

    /** @return array<string, array{PaymobWay}> */
    public static function ways(): array
    {
        return array_column(array_map(static fn (PaymobWay $way): array => [$way->name, [$way]], PaymobWay::cases()), 1, 0);
    }

    #[DataProvider('ways')]
    public function test_a_way_that_was_chosen_is_the_only_one_paymob_is_told_of(PaymobWay $way): void
    {
        $attempt = $this->attempt($this->chosen($way));
        $answer = $this->start($attempt);

        if ($way === PaymobWay::GOOGLE_PAY) {
            $this->assertSame([PaymentState::FAILED, 'not_sent_way_not_known_here', []], [$answer->state, $answer->said, $this->paymob->asked], 'Paymob has it in the Emirates only');

            return;
        }

        $this->assertSame([$this->numberOf($way)], $this->paymob->intentions[$attempt->id]['payment_methods']);
        $this->assertSame([PaymentState::WAITING, 125050], [$answer->state, $this->paymob->intentions[$attempt->id]['amount']]);

        $this->paymob->pay($attempt->id);
        $paid = $this->connector()->read($this->account(), $this->after($attempt, $answer));
        $this->assertSame([PaymentState::COLLECTED, (string) $this->numberOf($way)], [$paid->state, $paid->keep[PaymobConnector::KEPT_NUMBER_USED]]);
    }

    public function test_a_payment_without_a_chosen_way_shows_what_it_always_did(): void
    {
        $this->start($attempt = $this->attempt());

        $this->assertSame([$this->numberOf(PaymobWay::CARD), $this->numberOf(PaymobWay::WALLET), $this->numberOf(PaymobWay::APPLE_PAY)], $this->paymob->intentions[$attempt->id]['payment_methods']);
    }

    /** @return array<string, array{ChosenWay, array<string, string>, string}> */
    public static function waysThatAreNotSent(): array
    {
        return [
            'one wallet alone, which the page cannot show' => [new ChosenWay(PaymentMethodKind::MOBILE_WALLET, 'vodafone_cash'), [], 'way_not_known_here'],
            'a lender Paymob does not carry' => [new ChosenWay(PaymentMethodKind::PAY_LATER, 'octo'), [], 'way_not_known_here'],
            'a lender nobody named' => [new ChosenWay(PaymentMethodKind::PAY_LATER), [], 'way_not_known_here'],
            'a code of Fawry' => [new ChosenWay(PaymentMethodKind::PAY_CODE, 'fawry'), [], 'way_not_known_here'],
            'a lender without a number' => [new ChosenWay(PaymentMethodKind::PAY_LATER, 'valu'), ['integration_id_valu' => ''], 'integration_missing'],
            'a number of another way' => [new ChosenWay(PaymentMethodKind::PAY_LATER, 'valu', integration: '100'), [], 'integration_not_of_this_way'],
            'a number for another currency only' => [new ChosenWay(PaymentMethodKind::CARD), ['integration_id' => 'USD 901'], 'integration_missing'],
            'a number nobody can read' => [new ChosenWay(PaymentMethodKind::CARD), ['integration_id_mylo' => '12 or 13'], 'integration_not_readable'],
            'a bank without its plan' => [new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS, 'nbe'), [], 'bank_without_a_plan'],
            'a plan with a lender' => [new ChosenWay(PaymentMethodKind::PAY_LATER, 'valu', '123'), [], 'plan_not_of_this_way'],
            'a plan nobody gave out' => [new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS, plan: '999'), [], 'plan_not_given_for_this_amount'],
            'a plan of another bank' => [new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS, 'cib', '123'), [], 'plan_not_given_for_this_amount'],
        ];
    }

    /** @param array<string, string> $with */
    #[DataProvider('waysThatAreNotSent')]
    public function test_what_cannot_be_kept_as_it_was_chosen_is_not_sent(ChosenWay $way, array $with, string $reason): void
    {
        $answer = $this->start($this->attempt($way), $this->account($with));

        $this->assertSame([PaymentState::FAILED, 'not_sent_' . $reason, []], [$answer->state, $answer->said, $this->paymob->intentions]);
    }

    public function test_each_currency_has_a_number_of_its_own_and_an_old_account_needs_none(): void
    {
        $two = $this->account(['integration_id' => 'EGP 900, usd 901']);
        $this->start($inPounds = $this->attempt(), $two);
        $this->start($inDollars = $this->attemptThrough($two, '20.00', 'USD', 'EG', way: new ChosenWay(PaymentMethodKind::CARD)), $two);

        $this->assertSame(900, $this->paymob->intentions[$inPounds->id]['payment_methods'][0]);
        $this->assertSame([901], $this->paymob->intentions[$inDollars->id]['payment_methods']);
        $this->assertSame([['card', null, '901']], $this->named($this->connector()->ways($this->account(['integration_id' => 'USD 901'] + array_fill_keys(array_column(PaymobWay::cases(), 'value'), '')), 'USD')));
        $this->assertSame([['card', null, '11']], $this->named($this->connector()->ways($this->accountOf(PaymobConnector::KEY, ['integration_id' => '11'], region: 'egypt'), 'EGP')));
        $this->assertContains(['pay_later', 'valu', (string) $this->numberOf(PaymobWay::VALU)], $this->named($this->connector()->ways($this->account(), 'EGP')));
    }

    public function test_money_taken_through_a_number_that_was_not_asked_for_waits_for_a_person(): void
    {
        $attempt = $this->attempt($this->chosen(PaymobWay::VALU));
        $attempt = $this->after($attempt, $this->start($attempt));
        $this->paymob->pay($attempt->id, ['integration_id' => $this->numberOf(PaymobWay::SYMPL)]);

        $answer = $this->connector()->read($this->account(), $attempt);

        $this->assertSame([PaymentState::IN_REVIEW, 'taken_through_a_number_not_asked_for'], [$answer->state, $answer->said]);
    }

    public function test_a_kiosk_is_waited_for_shown_again_and_gives_nothing_back(): void
    {
        $attempt = $this->attempt($this->chosen(PaymobWay::KIOSK));
        $started = $this->start($attempt);
        $this->assertSame([ShownToPay::LINK, $started->redirectTo, 'paymob_kiosk'], [$started->shown->as, $started->shown->text, $started->shown->programme]);

        $attempt = $this->after($attempt, $started);
        $code = $this->paymob->pay($attempt->id, ['pending' => true, 'success' => false, 'source_data' => ['pan' => 'AGGREGATOR', 'type' => 'aggregator', 'sub_type' => 'AGGREGATOR']]);
        $this->assertSame(PaymentState::WAITING, $this->connector()->read($this->account(), $attempt)->state, 'a code is no money');
        $this->assertSame(PaymentState::WAITING, $this->start($attempt)->state);
        $this->assertCount(1, $this->paymob->intentions, 'the page opened again makes no new code');

        $this->paymob->change($code, ['pending' => false, 'success' => true]);
        $paid = $this->connector()->read($this->account(), $attempt);
        $this->assertSame(PaymentState::COLLECTED, $paid->state);
        $this->assertRefused('this_way_gives_nothing_back', $this->refund($this->after($attempt, $paid), '1250.50'));
    }

    #[DataProvider('ways')]
    public function test_a_part_is_given_back_only_where_the_way_allows_it(PaymobWay $way): void
    {
        if (in_array($way, [PaymobWay::GOOGLE_PAY, PaymobWay::KIOSK], true)) {
            $this->assertFalse($way === PaymobWay::KIOSK ? $way->givesBack() : $way->isOfferedIn(region: PaymobRegion::EGYPT));

            return;
        }

        $attempt = $this->paidBy($this->chosen($way));

        if (in_array($way, [PaymobWay::SEVEN, PaymobWay::PREMIUM], true)) {
            $this->assertRefused('this_way_gives_back_the_whole_only', $this->refund($attempt, '100.00'));
            $this->assertSame([RefundState::GIVEN_BACK, 125050], [($whole = $this->refund($attempt, '1250.50'))->state, $whole->units]);

            return;
        }

        $this->assertSame([RefundState::GIVEN_BACK, 10000], [($part = $this->refund($attempt, '100.00'))->state, $part->units]);
    }

    public function test_a_plan_of_a_bank_is_asked_for_again_and_sent_with_the_payment(): void
    {
        $this->start($attempt = $this->attempt(new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS, 'nbe', '124')));

        $this->assertSame(['/api/ecommerce/installment-plans/product', '/v1/intention/'], array_column($this->paymob->asked, 'path'));
        $this->assertSame(['public_key' => 'egy_pk_test_1', 'amount_cents' => 125050, 'currency' => 'EGP', 'integration_id' => $this->numberOf(PaymobWay::BANK_INSTALMENTS)], $this->paymob->asked[0]['body']);
        $this->assertSame(124, $this->paymob->intentions[$attempt->id]['pre_selected_plan']);

        $this->start($without = $this->attempt(new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS)));
        $this->assertArrayNotHasKey('pre_selected_plan', $this->paymob->intentions[$without->id]);
    }

    public function test_a_plan_nobody_can_confirm_now_is_not_sent(): void
    {
        $this->paymob->bankPlans = null;

        $answer = $this->start($this->attempt(new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS, plan: '123')));

        $this->assertSame([PaymentState::FAILED, 'not_sent_plan_not_confirmed', []], [$answer->state, $answer->said, $this->paymob->intentions]);
    }

    public function test_the_plans_are_read_as_they_were_given_and_nothing_is_divided(): void
    {
        $plans = $this->plans()->of($this->account(), ExactAmount::of('1250.50', 'EGP', 2));

        $this->assertSame(
            [['123', 'nbe', 12, 10421, '0', null], ['124', 'nbe', 6, 22000, '1.5', 750], ['200', 'cib', 3, 41684, null, null]],
            array_map(static fn (object $plan): array => array_values(get_object_vars($plan)), $plans),
        );
        $this->assertSame([], $this->plans()->of($this->account(), ExactAmount::of('1250.51', 'EGP', 2)), 'none for another amount');
    }

    public function test_the_widget_names_its_number_and_an_amount_in_piastres_and_no_secret(): void
    {
        $widget = $this->plans()->widget($this->account(), ExactAmount::of('1250.50', 'EGP', 2), customerCanSelect: true);

        $this->assertSame(['publicKey' => 'egy_pk_test_1', 'integrationId' => $this->numberOf(PaymobWay::BANK_INSTALMENTS), 'amount' => 125050, 'currency' => 'EGP', 'customerCanSelect' => true], $widget['options']);
        $this->assertDoesNotMatchRegularExpression('/latest|_sk_|api-eg|hmac/', json_encode($widget));
        $this->assertNull($this->plans()->widget($this->account(['integration_id_bank_instalments' => '']), ExactAmount::of('1250.50', 'EGP', 2), true), 'it would take the newest number by itself');
        $this->assertNull($this->plans()->widget($this->accountOf(PaymobConnector::KEY, ['public_key' => 'x', 'integration_id_bank_instalments' => '5'], region: 'uae'), ExactAmount::of('1250.50', 'EGP', 2), true));
    }

    public function test_a_link_is_bound_to_its_attempt_and_found_by_its_order(): void
    {
        $attempt = $this->attempt($this->chosen(PaymobWay::WALLET));
        $made = $this->connector()->link($this->account(), $attempt, new DateTimeImmutable('2030-01-10 10:00:00 UTC'), 'https://shop.example/told');

        $sent = $this->paymob->links[$attempt->id];
        $this->assertSame(['125050', (string) $this->numberOf(PaymobWay::WALLET), '2030-01-10T12:00:00', 'false', 'https://shop.example/told'], [$sent['amount_cents'], $sent['payment_methods'][0] . '', $sent['expires_at'], $sent['is_live'], $sent['notification_url']]);
        $this->assertSame([PaymentState::WAITING, ShownToPay::LINK, '2030-01-10T10:00:00+00:00'], [$made->state, $made->shown->as, $made->shown->endsAt]);

        $attempt = $this->after($attempt, $made);
        $this->paymob->pay($attempt->id, ['order' => ['id' => $sent['order'], 'merchant_order_id' => null]]);
        $this->assertSame(PaymentState::COLLECTED, $this->connector()->read($this->account(), $attempt)->state);
        $this->assertSame(PaymentState::COLLECTED, $this->connector()->link($this->account(), $attempt, new DateTimeImmutable('2030-01-10'), '')->state, 'no second link');
        $this->assertSame(PaymentState::COLLECTED, $this->connector()->end($this->account(), $attempt)->state, 'money that came is told and not cancelled');
        $this->assertCount(1, $this->paymob->links);
    }

    public function test_a_link_nobody_paid_by_is_ended_and_none_is_made_that_has_ended(): void
    {
        $attempt = $this->attempt();
        $attempt = $this->after($attempt, $this->connector()->link($this->account(), $attempt, new DateTimeImmutable('2030-01-10'), ''));

        $this->assertSame(PaymentState::CANCELLED, $this->connector()->end($this->account(), $attempt)->state);
        $this->assertTrue($this->paymob->links[$attempt->id]['ended']);

        $late = $this->connector()->link($this->account(), $this->attempt(), new DateTimeImmutable('2020-01-10'), '');
        $this->assertSame([PaymentState::FAILED, 'not_sent_the_link_has_ended'], [$late->state, $late->said]);
    }

    public function test_a_link_whose_answer_was_lost_is_not_made_again(): void
    {
        $attempt = $this->attempt();
        $ends = new DateTimeImmutable('2030-01-10');
        $this->connector()->link($this->account(), $attempt, $ends, '');

        $again = $this->connector()->link($this->account(), $attempt, $ends, '');

        $this->assertSame([PaymentState::UNKNOWN, 'reference_held_already'], [$again->state, $again->said]);
        $this->assertCount(1, $this->paymob->links);
    }

    private function assertRefused(string $why, RefundAnswer $answer): void
    {
        $this->assertSame([RefundState::REFUSED, 'not_sent_' . $why], [$answer->state, $answer->said]);
        $this->assertNotContains('/api/acceptance/void_refund/refund', array_column($this->paymob->asked, 'path'));
    }

    private function paidBy(ChosenWay $way): Attempt
    {
        $attempt = $this->attempt($way);
        $attempt = $this->after($attempt, $this->start($attempt));
        $this->paymob->pay($attempt->id);

        return $this->after($attempt, $this->connector()->read($this->account(), $attempt));
    }

    private function refund(Attempt $attempt, string $amount): RefundAnswer
    {
        return $this->connector()->refund($this->account(), $attempt, ExactAmount::of($amount, 'EGP', 2), 'key');
    }

    /** @param list<ChosenWay> $ways @return list<array{string, ?string, ?string}> */
    private function named(array $ways): array
    {
        return array_map(static fn (ChosenWay $way): array => [$way->kind->value, $way->programme, $way->integration], $ways);
    }

    private function chosen(PaymobWay $way): ChosenWay
    {
        return new ChosenWay(kind: $way->kind(), programme: $way->programme(), integration: (string) $this->numberOf($way));
    }

    /** Made up: one for each way. */
    private function numberOf(PaymobWay $way): int
    {
        return 100 + array_search($way, PaymobWay::cases(), true);
    }

    private function attempt(?ChosenWay $way = null): Attempt
    {
        return $this->attemptThrough($this->account(), '1250.50', 'EGP', 'EG', way: $way);
    }

    /** @param array<string, string> $with */
    private function account(array $with = []): AccountInUse
    {
        $numbers = array_combine(array_column(PaymobWay::cases(), 'value'), array_map(fn (PaymobWay $way): string => (string) $this->numberOf($way), PaymobWay::cases()));

        return $this->accountOf(PaymobConnector::KEY, $with + ['public_key' => 'egy_pk_test_1', 'secret_key' => 'egy_sk_test_1', 'api_key' => 'api-eg', 'hmac' => 'hmac-eg'] + $numbers, region: 'egypt', merchant: '501');
    }

    private function start(Attempt $attempt, ?AccountInUse $account = null): ProviderAnswer
    {
        return $this->connector()->start($account ?? $this->account(), $attempt, 'https://shop.example/back', 'https://shop.example/told');
    }

    private function connector(): PaymobConnector
    {
        return $this->aPaymobConnector();
    }

    private function plans(): PaymobBankPlans
    {
        return new PaymobBankPlans(new PaymobClient());
    }
}
