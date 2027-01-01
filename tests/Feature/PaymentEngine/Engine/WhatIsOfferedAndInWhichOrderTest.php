<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentRoutingRule;
use App\Services\Payments\Engine\Data\RoutingDecision;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\FakeConnector;

/** docs/payments/PROGRAM.md, rule 4: the rules of the panel beside the assignments, and what the choice costs. */
final class WhatIsOfferedAndInWhichOrderTest extends PaymentEngineTestCase
{
    private const QUERIES_AT_MOST = 13;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectors($this->fake, $this->paymobAsItStands());
        $this->thePlatformPaymobRow();
        $this->aShopThatCollects();
    }

    public function test_both_are_offered_and_the_old_one_keeps_its_place_until_a_rule_prefers_the_new_one(): void
    {
        self::assertSame([self::PAYMOB, FakeConnector::KEY], $this->offered($this->inTheShop()));

        $this->aRule(FakeConnector::KEY, PaymentRoutingRule::ACTION_PREFER);
        self::assertSame([FakeConnector::KEY, self::PAYMOB], $this->offered($this->inTheShop()));
    }

    public function test_what_is_hidden_stays_hidden_whatever_prefers_it_and_however_it_is_ranked(): void
    {
        $this->aRule(FakeConnector::KEY, PaymentRoutingRule::ACTION_HIDE, ['priority' => 900]);
        $this->aRule(FakeConnector::KEY, PaymentRoutingRule::ACTION_PREFER, ['priority' => 1]);
        PaymentAccountAssignment::query()->update(['priority' => 1]);

        $decision = $this->inTheShop();
        self::assertSame([self::PAYMOB], $this->offered($decision));
        self::assertSame([FakeConnector::KEY => ExclusionReason::HIDDEN_BY_RULE->value], $this->reasons($decision));

        $this->aRule(self::PAYMOB, PaymentRoutingRule::ACTION_HIDE);
        self::assertSame([], $this->offered($this->inTheShop()), 'Nothing is put in the place of what was hidden.');
    }

    public function test_a_rule_of_one_currency_or_one_channel_acts_there_alone(): void
    {
        $this->aRule(FakeConnector::KEY, PaymentRoutingRule::ACTION_HIDE, ['channel' => PaymentChannel::IOS->value]);
        $this->aRule(FakeConnector::KEY, PaymentRoutingRule::ACTION_HIDE, ['for_currency' => 'KWD']);

        self::assertContains(FakeConnector::KEY, $this->offered($this->inTheShop()));
        self::assertContains(FakeConnector::KEY, $this->offered($this->inTheShop(PaymentChannel::ANDROID)));
        self::assertNotContains(FakeConnector::KEY, $this->offered($this->inTheShop(PaymentChannel::IOS)));
    }

    public function test_with_the_settings_of_a_new_gateway_closed_the_old_one_is_offered_as_before(): void
    {
        DB::table('payment_gateway_offers')->update(['is_on' => false]);

        $decision = $this->inTheShop();

        self::assertSame([self::PAYMOB], $this->offered($decision));
        self::assertNull($decision->offers[0]->accountId);
    }

    /** Forty accounts ask no more of the database than one, and nobody outside is asked. */
    public function test_the_choice_asks_the_database_as_often_with_forty_accounts_as_with_one_and_no_provider(): void
    {
        $this->inTheShop();
        $withOne = $this->queriesOf(fn (): RoutingDecision => $this->inTheShop());
        $company = (int) PaymentAccountAssignment::query()->value('company_id');
        for ($number = 1; $number < 40; $number++) {
            $account = $this->aMerchant(company: $company, merchant: "M-$number");
            $this->anAssignment($account, 'AE', $company, 'AED', ['priority' => 100 + $number]);
        }

        $withForty = $this->queriesOf(fn (): RoutingDecision => $this->inTheShop());
        $decision = $this->inTheShop();

        self::assertSame($withOne, $withForty);
        self::assertLessThanOrEqual(self::QUERIES_AT_MOST, $withForty);
        self::assertContains(FakeConnector::KEY, $this->offered($decision));
        self::assertSame([], $this->fake->provider->calls);
    }

    private function queriesOf(callable $choice): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $choice();
        $asked = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $asked;
    }

    private function inTheShop(PaymentChannel $channel = PaymentChannel::WEB): RoutingDecision
    {
        return $this->decide($this->aContext('AE', (int) PaymentAccountAssignment::query()->value('company_id'), 'AED', channel: $channel));
    }

    /** @param array<string, mixed> $instead */
    private function aRule(string $gateway, string $action, array $instead = []): void
    {
        PaymentRoutingRule::query()->create(['name' => 'A rule', 'gateway_code' => $gateway, 'action' => $action, 'status' => PaymentRoutingRule::STATUS_ACTIVE, 'priority' => 10, ...$instead]);
    }
}
