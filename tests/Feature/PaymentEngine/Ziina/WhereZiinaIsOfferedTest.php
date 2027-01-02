<?php

namespace Tests\Feature\PaymentEngine\Ziina;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\RefundState;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAttempt;
use App\Models\PaymentRoutingRule;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\PaysWithZiinaThroughTheEngine;
use Tests\TestCase;

/** Who is offered Ziina, through which account and in which place, and that the server refuses it to everybody else. Ziina itself is simulated. */
final class WhereZiinaIsOfferedTest extends TestCase
{
    use PaysWithZiinaThroughTheEngine;

    public function test_a_shop_that_has_it_off_pays_as_it_always_did_and_ziina_hears_nothing(): void
    {
        $this->thePlatformPaymobRow();
        $company = $this->aCompanyIn('SA');
        $this->aZiinaAccount(company: $company);

        $payment = $this->aPaymentStartedIn(country: 'SA', currency: 'SAR', amount: 100.0);

        self::assertSame(self::PAYMOB, $payment->payment_method);
        self::assertSame([self::PAYMOB], $this->offered($this->decide($this->aContext('SA', $company, 'SAR'))));
        self::assertSame([ZiinaConnector::KEY => 'market_off'], $this->reasons($this->decide($this->aContext('SA', $company, 'SAR', gateway: ZiinaConnector::KEY))));
        $this->assertRefused(ExclusionReason::MARKET_OFF, fn () => $this->aZiinaPayment(market: 'SA', currency: 'SAR'));
        self::assertSame([0, 1, []], [PaymentAttempt::query()->count(), DB::table('payment_requests')->count(), $this->ziina->asked]);
    }

    public function test_it_is_offered_in_the_one_market_it_was_opened_in_and_opens_no_other(): void
    {
        $account = $this->aShopWithZiina();
        $company = $account->legalEntity ?? (int) $account->legal_entity_id;

        self::assertSame([ZiinaConnector::KEY], $this->offered($this->decide($this->aContext('AE', $company, 'AED'))));
        foreach (['SA' => 'SAR', 'KW' => 'KWD', 'QA' => 'QAR', 'EG' => 'EGP', 'SY' => 'SYP'] as $market => $currency) {
            self::assertSame([], $this->offered($this->decide($this->aContext($market, $company, $currency))), $market);
        }
    }

    public function test_one_account_collects_three_currencies_each_market_has_its_own_order_and_stopping_one_leaves_the_rest(): void
    {
        $company = $this->aCompanyIn('AE');
        $account = $this->aZiinaAccount(company: $company);
        $this->opensZiinaBeside(...$others = [new FakeConnector(['key' => 'pay_one']), new FakeConnector(['key' => 'pay_two'])]);
        $places = ['AE' => ['AED', 0], 'SA' => ['SAR', 1], 'KW' => ['KWD', 2]];
        foreach ($places as $market => [$currency, $place]) {
            if ($market !== 'AE') {
                $this->sellsIn(company: $company, market: $market);
            }
            $this->ziinaTakes(account: $account, market: $market, company: $company, currency: $currency, position: $place * 10 + 5);
            foreach ($others as $number => $other) {
                $key = $other->describe()->key;
                $this->anAssignment($this->aMerchant(company: $company, gateway: $key), $market, $company, $currency);
                $this->isOffered($market, $key, ['position' => ($number + 1) * 10]);
            }
        }

        $paid = [];
        foreach ($places as $market => [$currency, $place]) {
            self::assertSame($place, array_search(ZiinaConnector::KEY, $this->offered($this->decide($this->aContext($market, $company, $currency))), true), $market);
            $paid[$market] = $this->onZiinasPage(market: $market, currency: $currency);
            $this->ziina->becomes($paid[$market]->providerReference, 'completed');
        }
        self::assertSame(['AED' => 10000, 'SAR' => 10000, 'KWD' => 100000], array_column(array_map($this->sentFor(...), $paid), 'amount', 'currency_code'));
        self::assertSame([$account->id], array_values(array_unique(array_map(static fn ($one): int => $one->route->accountId, $paid))));

        PaymentAccountAssignment::query()->where(['market' => 'SA', 'gateway' => ZiinaConnector::KEY])->update(['is_on' => false]);
        $this->assertRefused(ExclusionReason::NOT_IN_FORCE, fn () => $this->aZiinaPayment(market: 'SA', currency: 'SAR'));
        foreach ($paid as $attempt) {
            $this->comesBack(attempt: $attempt)->assertRedirectContains('payment-success');
            $this->assertPaidOnce($attempt);
        }
        self::assertSame(RefundState::WAITING, $this->givesBack(attempt: $paid['SA'], amount: '40.00', askedAs: 'one')->state);
        $this->onZiinasPage(market: 'AE', currency: 'AED');
        $this->onZiinasPage(market: 'KW', currency: 'KWD');
    }

    public function test_another_company_does_not_collect_without_a_mandate(): void
    {
        $seller = $this->aCompanyIn('SA');
        $account = $this->aZiinaAccount(company: $this->aCompanyIn('AE'));
        $this->ziinaTakes(account: $account, market: 'SA', company: $seller, currency: 'SAR');

        $this->assertRefused(ExclusionReason::ANOTHER_COMPANY, fn () => $this->aZiinaPayment(market: 'SA', currency: 'SAR'));
        self::assertSame([], $this->ziina->asked);

        $mandates = app(CollectionMandates::class);
        $mandates->approve($mandates->write(accountId: $account->id, sellingCompanyId: $seller->id, market: 'SA', from: now()->subDay(), until: null, document: 'Paper', providerConfirmation: 'Letter', by: 1), by: 2);
        self::assertSame((int) $seller->id, $this->onZiinasPage(market: 'SA', currency: 'SAR')->route->company, 'The company that sells stays the one on the invoice.');
    }

    public function test_two_accounts_take_two_currencies_of_one_market_and_two_that_say_the_same_take_nothing(): void
    {
        $company = $this->aCompanyIn('AE');
        $dirhams = $this->aZiinaAccount(company: $company, token: 'token-of-dirhams');
        $dinars = $this->aZiinaAccount(company: $company, token: 'token-of-dinars');
        $this->ziinaTakes(account: $dirhams, market: 'AE', company: $company, currency: 'AED');
        $this->anAssignment($dinars, 'AE', $company, 'KWD');

        foreach ([[$dirhams, 'AED'], [$dinars, 'KWD']] as [$account, $currency]) {
            $attempt = $this->onZiinasPage(currency: $currency);
            self::assertSame([$account->id, $account->external_merchant], [$attempt->route->accountId, $this->ziina->intent($attempt->providerReference)['account_id']]);
        }
        $this->assertRefused(ExclusionReason::CURRENCY, fn () => $this->aZiinaPayment(currency: 'QAR'));

        $this->anAssignment($dinars, 'AE', $company, 'AED');
        $alike = $this->decide($this->aContext('AE', $company, 'AED'));
        self::assertSame([], $alike->offers);
        self::assertSame(2, count(array_keys(array_column($alike->excluded, 'reason'), ExclusionReason::TWO_ACCOUNTS_ALIKE, true)));
        $this->assertRefused($alike->excluded[0]->reason, fn () => $this->aZiinaPayment());
    }

    public function test_hiding_comes_before_preferring_and_the_start_follows_what_was_shown(): void
    {
        $account = $this->aShopWithZiina();
        $company = (int) $account->legal_entity_id;
        $this->opensZiinaBeside(new FakeConnector(['key' => 'hidden_pay']), new FakeConnector(['key' => 'plain_pay']));
        foreach (['hidden_pay', 'plain_pay'] as $key) {
            $this->anAssignment($this->aMerchant(company: $company, gateway: $key), 'AE', $company, 'AED');
            $this->isOffered('AE', $key);
        }
        $this->aRule('hidden_pay', PaymentRoutingRule::ACTION_PREFER, ['priority' => 1]);
        $this->aRule('hidden_pay', PaymentRoutingRule::ACTION_HIDE);
        $this->aRule(ZiinaConnector::KEY, PaymentRoutingRule::ACTION_PREFER, ['priority' => 2]);

        self::assertSame([ZiinaConnector::KEY, 'plain_pay'], $this->offered($this->decide($this->aContext('AE', $company, 'AED'))));
        $this->assertRefused(ExclusionReason::HIDDEN_BY_RULE, fn () => $this->anAttempt(gateway: 'hidden_pay'));
        $this->onZiinasPage();
    }

    public function test_it_is_refused_on_another_channel_and_after_an_address_it_does_not_serve(): void
    {
        $account = $this->aShopWithZiina();
        $company = (int) $account->legal_entity_id;
        PaymentAccountAssignment::query()->update(['channels' => json_encode([PaymentChannel::WEB->value])]);

        self::assertSame([$account->id => 'channel'], $this->reasons($this->decide($this->aContext('AE', $company, 'AED', channel: PaymentChannel::ANDROID))));
        request()->merge(['payment_request_from' => 'app']);
        $this->assertRefused(ExclusionReason::CHANNEL, fn () => $this->aZiinaPayment());
        request()->replace([]);

        $this->aRule(ZiinaConnector::KEY, PaymentRoutingRule::ACTION_HIDE, ['country' => 'QA']);
        $order = $this->anOrderOf(market: 'AE', company: $company);
        self::assertSame([ZiinaConnector::KEY], $this->offered($this->decide($this->aContext('AE', $company, 'AED'))));
        DB::table('orders')->where('id', $order)->update(['shipping_address_data' => json_encode(['country' => 'QA'])]);
        $this->assertRefused(ExclusionReason::HIDDEN_BY_RULE, fn () => $this->aZiinaPayment(order: $order));
        self::assertSame([], $this->ziina->asked);
    }

    public function test_dinars_are_taken_exactly_or_not_offered_and_the_rule_is_ziinas_alone(): void
    {
        $company = $this->aCompanyIn('KW');
        $this->ziinaTakes(account: $this->aZiinaAccount(company: $company), market: 'KW', company: $company, currency: 'KWD');
        $this->opensZiinaBeside(new FakeConnector());
        $this->anAssignment($this->aMerchant(company: $company, country: 'KW'), 'KW', $company, 'KWD');
        $this->isOffered('KW');

        $attempt = $this->onZiinasPage(market: 'KW', currency: 'KWD', amount: 1.230);
        self::assertSame([1230, 'KWD', '1.23'], [$this->sentFor($attempt)['amount'], $this->sentFor($attempt)['currency_code'], $attempt->route->amount]);

        self::assertSame([FakeConnector::KEY], $this->offered($this->decide($this->aContext('KW', $company, 'KWD', amount: '1.234'))));
        $this->assertRefused(ExclusionReason::AMOUNT_NOT_EXACT, fn () => $this->aZiinaPayment(market: 'KW', currency: 'KWD', amount: 1.234));
        self::assertCount(1, $this->ziina->askedTo('POST', '/payment_intent'));
    }

    public function test_under_two_dirhams_it_is_not_offered_and_the_rule_is_ziinas_alone(): void
    {
        $company = (int) $this->aShopWithZiina()->legal_entity_id;
        $this->opensZiinaBeside(new FakeConnector());
        $this->anAssignment($this->aMerchant(company: $company), 'AE', $company, 'AED');
        $this->isOffered('AE');

        foreach (['1.99' => [FakeConnector::KEY], '2.00' => [FakeConnector::KEY, ZiinaConnector::KEY]] as $amount => $expected) {
            self::assertEqualsCanonicalizing($expected, $this->offered($this->decide($this->aContext('AE', $company, 'AED', amount: (string) $amount))), (string) $amount);
        }
        $this->assertRefused(ExclusionReason::AMOUNT_BELOW, fn () => $this->aZiinaPayment(amount: 1.99));
        self::assertSame([], $this->ziina->asked);
        self::assertSame(200, $this->sentFor($this->onZiinasPage(amount: 2))['amount']);
    }

    public function test_where_nothing_is_offered_nothing_is_put_in_its_place_and_an_old_app_that_names_it_is_refused(): void
    {
        $account = $this->aShopWithZiina();
        $company = (int) $account->legal_entity_id;
        PaymentAccountAssignment::query()->update(['is_on' => false]);

        $decision = $this->decide($this->aContext('AE', $company, 'AED', channel: PaymentChannel::ANDROID));
        self::assertSame([[], [$account->id => 'not_in_force']], [$decision->offers, $this->reasons($decision)]);
        request()->merge(['payment_request_from' => 'app']);
        $this->assertRefused(ExclusionReason::NOT_IN_FORCE, fn () => $this->aPaymentStartedIn(country: 'AE', currency: 'AED', amount: 100.0, gateway: ZiinaConnector::KEY));
        self::assertSame([0, 0, []], [PaymentAttempt::query()->count(), DB::table('payment_requests')->count(), $this->ziina->asked]);
    }

    /** @param array<string, mixed> $facts */
    private function aRule(string $gateway, string $action, array $facts = []): void
    {
        PaymentRoutingRule::query()->create(['name' => $gateway . ' ' . $action, 'gateway_code' => $gateway, 'action' => $action, 'status' => PaymentRoutingRule::STATUS_ACTIVE, ...$facts]);
    }

    private function assertRefused(ExclusionReason $why, callable $start): void
    {
        try {
            $start();
        } catch (PaymentWayNotOfferedException $refusal) {
            self::assertSame($why, $refusal->reason);

            return;
        }
        self::fail('A payment was started that is not offered.');
    }
}
