<?php

namespace Tests\Feature\PaymentEngine\Iraq\Wayl;

use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Iraq\Wayl\WaylConnector;
use PHPUnit\Framework\Attributes\DataProvider;

/** Against a simulator alone. */
final class ARefundThroughWaylTest extends WaylTestCase
{
    public function test_a_refund_that_is_requested_is_not_given_back_until_wayl_says_so(): void
    {
        $paid = $this->paid();
        for ($time = 1; $time <= 10; $time++) {
            $refund = $this->giveBack($paid, '10000', 'the-same');
        }
        $this->assertSame([RefundState::WAITING, 10000, 1], [$refund->state, (int) $refund->units, $this->provider->timesAsked('POST refunds')]);
        $this->assertSame('15000', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid)));

        $this->decides($refund, 'Refunded');
        $this->assertSame(RefundState::GIVEN_BACK, app(GivesMoneyBack::class)->read(refund: $refund)->state);
        $this->assertSame(RefundState::WAITING, $this->giveBack($paid, '15000', 'the-rest')->state);
    }

    #[DataProvider('refusals')]
    public function test_what_wayl_refuses_later_is_free_to_be_given_again(string $status): void
    {
        $paid = $this->paid();
        $refund = $this->giveBack($paid, '25000', 'one');
        $this->decides($refund, $status);

        $this->assertSame(RefundState::REFUSED, app(GivesMoneyBack::class)->read(refund: $refund)->state);
        $this->assertSame(RefundState::WAITING, $this->giveBack($paid, '25000', 'two')->state);
    }

    public static function refusals(): array
    {
        return [['Rejected'], ['Cancelled']];
    }

    public function test_a_refund_that_stands_at_wayl_already_is_not_asked_for_a_second_time(): void
    {
        $paid = $this->paid();
        // Asked for on the site of Wayl, where the engine does not see it.
        $this->provider->refunds['REFUND-BY-HAND'] = ['id' => 'REFUND-BY-HAND', 'reason' => 'by hand', 'referenceId' => $paid->id, 'amount' => 20000, 'status' => 'Requested'];

        $refused = $this->giveBack($paid, '25000', 'one');
        $this->assertSame(RefundState::REFUSED, $refused->state);
        $this->assertSame(0, $this->provider->timesAsked('POST refunds'));

        $this->assertSame(RefundState::WAITING, $this->giveBack($paid, '5000', 'two')->state);
    }

    public function test_a_lost_answer_is_looked_for_and_never_sent_again(): void
    {
        $found = $this->paid();
        $this->provider->loseTheAnswerTo('POST refunds');
        $refund = $this->giveBack($found, '25000', 'one');
        $this->assertSame([RefundState::WAITING, 1], [$refund->state, count($this->provider->refunds)]);
        $this->assertSame(array_key_first($this->provider->refunds), $refund->provider_reference);

        $unread = $this->paid();
        $this->provider->loseTheAnswerTo('GET refunds');
        $this->assertSame(RefundState::REFUSED, $this->giveBack($unread, '25000', 'one')->state);
        $this->assertCount(1, $this->provider->refunds);
    }

    public function test_less_than_wayl_gives_back_is_refused_before_it_is_asked(): void
    {
        $paid = $this->paid();

        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '999', 'one')->state);
        $this->assertSame(0, $this->provider->timesAsked('POST refunds'));
    }

    public function test_the_reason_is_as_long_as_wayl_asks_in_every_language_and_carries_nothing_a_person_wrote(): void
    {
        foreach (glob(resource_path('lang/*/new-messages.php')) as $file) {
            $reason = (require $file)['wayl_refund_reason'] . ' ' . str_repeat('0', 36);
            $this->assertGreaterThanOrEqual(100, mb_strlen($reason), $file);
        }
    }

    public function test_after_the_shop_moved_to_another_account_money_goes_back_through_the_one_that_took_it(): void
    {
        $paid = $this->paid();
        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $this->aMerchant(company: $this->account->legal_entity_id, country: 'IQ', gateway: WaylConnector::KEY, merchant: 'W-8', secrets: $this->keysOf(merchant: 'W-8'));

        $this->assertSame(RefundState::WAITING, $this->giveBack($paid, '25000', 'one')->state);
        $this->assertSame('key-W-1', end($this->provider->asked)['key']);
    }

    private function decides(PaymentAttemptRefund $refund, string $status): void
    {
        $this->provider->refunds[$refund->provider_reference]['status'] = $status;
    }
}
