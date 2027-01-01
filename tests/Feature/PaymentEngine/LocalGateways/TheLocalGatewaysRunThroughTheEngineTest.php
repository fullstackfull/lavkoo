<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\AccountStanding;
use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Accounts\StandingOfAccounts;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Engine\Accounts\WritesAContract;
use App\Services\Payments\GatewayAccountSecrets;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\SimulatedMtnCash;
use Tests\Support\Payments\SimulatedPaymob;
use Tests\Support\Payments\WalksALocalPayment;

/** The three connectors through the real engine: routed, stored, started, read and settled by the code customers run, against simulators alone. */
final class TheLocalGatewaysRunThroughTheEngineTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;
    use WalksALocalPayment;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_egypt_and_saudi_arabia_pay_at_the_same_moment_each_at_its_own_host(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $egypt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $saudi = $this->started($this->aPaymobAttempt('SA', 'SAR', 80));

        $this->assertSame(['https://accept.paymob.com', 'https://ksa.paymob.com'], array_column($paymob->asked, 'host'));
        $this->assertSame([12550, 8000], array_column(array_column($paymob->asked, 'body'), 'amount'));
        $paid = [$paymob->pay($egypt->id), $paymob->pay($saudi->id)];

        // The customer of Egypt comes back while the shop serves Saudi Arabia, and the other way round.
        $this->inStorefront('SA', fn () => $this->comesBack($egypt)->assertRedirectContains('payment-success'));
        $this->inStorefront('EG', fn () => $this->comesBack($saudi)->assertRedirectContains('payment-success'));

        $this->assertSettledOnce($egypt, (string) $paid[0]);
        $this->assertSettledOnce($saudi, (string) $paid[1]);
        $asked = array_slice($paymob->asked, 2);
        $this->assertSame(['https://accept.paymob.com', 'https://ksa.paymob.com'], array_values(array_unique(array_column($asked, 'host'))));
    }

    public function test_a_notification_settles_once_though_nobody_came_back_and_it_was_told_ten_times(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $paid = $paymob->pay($attempt->id);

        for ($time = 1; $time <= 10; $time++) {
            $this->assertTrue($this->isHeard($paymob->notification($paid), $attempt->route->accountId));
        }

        $this->assertSettledOnce($attempt, (string) $paid);
    }

    public function test_a_declined_try_is_not_the_end_of_an_intention_that_is_paid_after_it(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $declined = $paymob->pay($attempt->id, ['success' => false]);
        $this->isHeard($paymob->notification($declined), $attempt->route->accountId);
        $this->assertSame([PaymentState::FAILED, null], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->provider_reference]);

        $paid = $paymob->pay($attempt->id);
        $this->isHeard($paymob->notification($paid), $attempt->route->accountId);
        $this->isHeard($paymob->notification($declined), $attempt->route->accountId);

        $this->assertSettledOnce($attempt, (string) $paid);
    }

    public function test_money_that_is_held_is_no_collection_until_it_was_captured(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $held = $paymob->pay($attempt->id, ['is_auth' => true]);
        $this->comesBack($attempt)->assertOk();

        $this->assertSame(PaymentState::AUTHORISED, $this->rowOf($attempt)->state);
        $this->assertSame(0, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);

        $paymob->change($held, ['captured_amount' => 12550]);
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, (string) $held);
    }

    public function test_a_notification_signed_for_another_account_or_changed_on_the_way_is_not_heard(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $paid = $paymob->pay($attempt->id);
        $saudi = (int) PaymentGatewayAccount::query()->where('external_merchant', '601')->value('id');

        $this->assertFalse($this->isHeard($paymob->notification($paid), $saudi));
        $this->assertFalse($this->isHeard($paymob->notification($paid, ['amount_cents' => 1]), $attempt->route->accountId));
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);
    }

    public function test_money_at_another_figure_or_of_the_other_environment_waits_for_a_person(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();

        foreach ([['amount_cents' => 12549], ['is_live' => true], ['currency' => 'USD']] as $as) {
            $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
            $paymob->pay($attempt->id, $as);
            $this->comesBack($attempt)->assertOk();
            $row = $this->rowOf($attempt);
            $this->assertSame(PaymentState::IN_REVIEW, $row->state, (string) json_encode($as));
            $this->assertNotNull($row->raised);
            $this->assertFalse((bool) PaymentRequest::query()->findOrFail($attempt->paymentRequestId)->is_paid);
        }
    }

    public function test_paymera_is_asked_by_its_own_number_and_a_late_acceptance_is_held_for_a_person_as_it_names_no_currency(): void
    {
        $paymera = $this->aPaymeraTerminal();
        $attempt = $this->started($this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: PaymeraConnector::KEY));
        $this->assertSame('PM-1', $attempt->providerReference);

        $this->comesBack($attempt)->assertOk();
        $this->assertSame(PaymentState::WAITING, $this->rowOf($attempt)->state);

        $paymera->becomes('PM-1', ['status' => 'A', 'rrn' => 'R-1']);
        $this->comesBack($attempt)->assertOk();
        $this->assertLeftToAPerson($attempt);
        $this->assertCount(1, array_filter($paymera->asked, static fn (array $one): bool => str_ends_with($one['url'], 'create-payment')));
    }

    public function test_a_paid_invoice_of_mtn_settles_once_where_the_one_currency_of_the_contract_is_meant(): void
    {
        $mtn = $this->anMtnTerminal();
        PaymentGatewayAccount::query()->sole()->forceFill(app(WritesAContract::class)->written(given: [
            'agreed_currencies' => ['SYP' => ['confirmed_by' => 'Mail of MTN', 'confirmed_on' => now()->toDateString()]], 'contract_terms' => ['silent_currencies' => ['SYP']],
        ]))->save();
        $attempt = $this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: MtnCashConnector::KEY);
        $this->started($attempt);
        $page = '/payment/mtn-cash-code/' . $attempt->paymentRequestId;
        $this->postJson("$page/send", ['phone' => '0944123456'])->assertOk();
        $this->postJson("$page/confirm", ['otp' => SimulatedMtnCash::CODE])->assertOk();
        $this->assertCount(1, $mtn->invoices);

        $this->comesBack($attempt);
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, (string) $this->rowOf($attempt)->provider_reference);
    }

    public function test_an_egyptian_price_is_the_same_to_the_piastre_where_it_is_asked_settled_and_kept(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 1250.50));
        $this->assertSame([125050, 'EGP'], [$paymob->asked[0]['body']['amount'], $paymob->asked[0]['body']['currency']]);

        $paid = $paymob->pay($attempt->id);
        $this->comesBack($attempt);

        $this->assertSettledOnce($attempt, (string) $paid);
        $row = $this->rowOf($attempt);
        $this->assertSame([125050, 'EGP', '1250.50'], [(int) $row->units, $row->currency, number_format((float) $row->amount, 2, '.', '')]);
    }

    public function test_money_of_egypt_that_comes_after_the_order_was_cancelled_ships_nothing(): void
    {
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', '501')->value('legal_entity_id');
        $order = $this->anOrderOf('EG', $company, 125.50);
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50, $order));
        DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);

        $this->isHeard($paymob->notification($paymob->pay($attempt->id)), $attempt->route->accountId);

        $this->assertSame([PaymentState::COLLECTED, AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->raised]);
        $this->assertSame([], CountsWhatWasPaidFor::$times);
    }

    public function test_no_key_and_no_customer_is_written_into_the_log_by_a_payment_of_paymob(): void
    {
        $logged = '';
        Event::listen(MessageLogged::class, static function (MessageLogged $line) use (&$logged): void {
            $logged .= $line->message . json_encode($line->context);
        });
        $paymob = $this->paymobInEgyptAndSaudiArabia();
        $lost = $this->aPaymobAttempt('EG', 'EGP', 125.50);
        $paymob->loseTheNextAnswer();
        $this->started($lost);
        $attempt = $this->started($this->aPaymobAttempt('EG', 'EGP', 125.50));
        $paid = $paymob->pay($attempt->id);
        $this->isHeard($paymob->notification($paid, signedWith: 'another key'), $attempt->route->accountId);
        $this->isHeard($paymob->notification($paid), $attempt->route->accountId);
        $this->assertSettledOnce($attempt, (string) $paid);

        foreach (['egy_sk_test', 'egy_pk_test', 'api-egy', 'hmac-egy', 'Mona', 'mona@', '1001234567'] as $secret) {
            $this->assertStringNotContainsString($secret, $logged);
        }
    }

    public function test_a_terminal_of_mtn_is_offered_only_for_what_its_own_coins_can_make(): void
    {
        $this->anMtnTerminal(coins: '1');
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', 'TERM-1')->value('legal_entity_id');
        $of = fn (string $amount): object => $this->decide($this->aContext(market: 'SY', company: $company, currency: 'SYP', amount: $amount));

        $this->assertSame([], $this->offered($of('12.75')));
        $this->assertSame([ExclusionReason::AMOUNT_NOT_EXACT->value], array_values($this->reasons($of('12.75'))));
        $this->assertSame([MtnCashConnector::KEY], $this->offered($of('1500.00')));
        $this->assertSame(1500, $this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: MtnCashConnector::KEY)->route->units);
    }

    public function test_an_account_of_mtn_is_not_opened_while_the_address_of_its_contract_is_missing(): void
    {
        $mtn = $this->anMtnTerminal();
        config(['mtn_cash.hosts' => []]);
        $account = PaymentGatewayAccount::query()->where('external_merchant', 'TERM-1')->sole();
        $accounts = app(MerchantAccounts::class);

        foreach ([fn () => $accounts->verify(account: $account, by: 1), fn () => $accounts->switch(account: $account, on: true)] as $opening) {
            try {
                $opening();
                $this->fail('the account was opened');
            } catch (DomainException $refused) {
                $this->assertSame(AccountStanding::ADDRESS_IS_MISSING->value, $refused->getMessage());
            }
        }
        $this->assertSame([AccountStanding::ADDRESS_IS_MISSING], array_column(app(StandingOfAccounts::class)->of(account: $account), 'standing'));
        $decision = $this->decide($this->aContext(market: 'SY', company: (int) $account->legal_entity_id, currency: 'SYP', amount: '1500'));
        $this->assertSame([], $this->offered($decision));
        $this->assertSame([ExclusionReason::ADDRESS_OF_THE_CONTRACT->value], array_values($this->reasons($decision)));
        $this->assertSame([], $mtn->asked);
    }

    public function test_an_amount_paymera_has_no_figure_for_is_not_offered_and_says_why(): void
    {
        $paymera = $this->aPaymeraTerminal();
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', 'T-1')->value('legal_entity_id');
        $decision = $this->decide($this->aContext(market: 'SY', company: $company, currency: 'SYP', amount: '12.75'));

        $this->assertSame([], $this->offered($decision));
        $this->assertSame([ExclusionReason::AMOUNT_NOT_EXACT->value], array_values($this->reasons($decision)));
        $this->expectException(PaymentWayNotOfferedException::class);
        try {
            $this->anAttempt(market: 'SY', currency: 'SYP', amount: 12.75, gateway: PaymeraConnector::KEY);
        } finally {
            $this->assertSame([], $paymera->asked);
        }
    }

    public function test_a_paymera_terminal_of_another_currency_is_never_asked(): void
    {
        $paymera = $this->aPaymeraTerminal();
        $account = PaymentGatewayAccount::query()->sole();
        app(GatewayAccountSecrets::class)->put(account: $account, secrets: ['terminal_currency' => 'USD']);
        $account->save();
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', 'T-1')->value('legal_entity_id');
        $decision = $this->decide($this->aContext(market: 'SY', company: $company, currency: 'SYP', amount: '1500'));

        $this->assertSame([[], [ExclusionReason::TERMINAL_NOT_RECORDED->value]], [$this->offered($decision), array_values($this->reasons($decision))]);
        $this->assertSame([AccountStanding::TERMINAL_NOT_RECORDED], array_column(app(StandingOfAccounts::class)->of(account: $account), 'standing'), 'the panel says why');
        $this->expectException(PaymentWayNotOfferedException::class);
        try {
            $this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: PaymeraConnector::KEY);
        } finally {
            $this->assertSame([], $paymera->asked);
        }
    }

    public function test_an_answer_without_a_currency_settles_only_where_the_contract_says_that_its_one_currency_is_meant(): void
    {
        $paymera = $this->aPaymeraTerminal();
        $account = PaymentGatewayAccount::query()->sole();
        $begunBefore = $this->started($this->anAttempt(market: 'SY', currency: 'SYP', amount: 1500, gateway: PaymeraConnector::KEY));
        $facts = ['confirmed_by' => 'Mail of Paymera', 'confirmed_on' => now()->toDateString()];
        $write = fn (array $currencies): array => app(WritesAContract::class)->written(given: ['agreed_currencies' => array_fill_keys($currencies, $facts), 'contract_terms' => ['silent_currencies' => ['SYP']]]);
        try {
            $write(['SYP', 'USD']);
            $this->fail('Nobody can tell which of two currencies is meant.');
        } catch (DomainException $refused) {
            $this->assertSame('the_currency_is_taken_as_told_only_where_the_contract_has_this_one_alone', $refused->getMessage());
        }
        $account->forceFill($write(['SYP']))->save();
        $begunAfter = $this->started($this->anAttempt(market: 'SY', currency: 'SYP', amount: 2500, gateway: PaymeraConnector::KEY));

        foreach ([$begunBefore, $begunAfter] as $at => $attempt) {
            $paymera->becomes('PM-' . ($at + 1), ['status' => 'A', 'rrn' => 'R-' . ($at + 1)]);
            $this->comesBack($attempt);
        }

        $this->assertLeftToAPerson($begunBefore);
        $this->assertSettledOnce($begunAfter, (string) $begunAfter->providerReference);
    }

    public function test_opening_paymera_does_not_open_mtn_cash(): void
    {
        $this->aPaymeraTerminal();
        $this->connectors(app(PaymeraConnector::class), app(MtnCashConnector::class));
        $company = (int) PaymentGatewayAccount::query()->where('external_merchant', 'T-1')->value('legal_entity_id');

        $this->assertSame([PaymeraConnector::KEY], $this->offered($this->decide($this->aContext(market: 'SY', company: $company, currency: 'SYP', amount: '1500'))));
    }

    /** @return array<string, array{string}> */
    public static function theThree(): array
    {
        return ['paymob' => [PaymobConnector::class], 'paymera' => [PaymeraConnector::class], 'mtn cash' => [MtnCashConnector::class]];
    }

    #[DataProvider('theThree')]
    public function test_a_shop_that_moved_nothing_has_no_row_no_call_and_no_offer(string $connector): void
    {
        $this->connectors(app($connector));
        $asked = SimulatedPaymob::open();

        $this->assertSame([], $this->offered($this->decide($this->aContext(market: 'SA', company: $this->aCompanyIn('SA'), currency: 'SAR'))));
        $this->assertSame([0, 0], [PaymentGatewayMove::query()->count(), PaymentGatewayOffer::query()->count()]);
        $this->assertSame(0, DB::table('payment_attempts')->count());
        $this->assertSame([], $asked->asked);
    }
}
