<?php

namespace Tests\Feature\Marketplace;

use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Models\VendorSettlement;
use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\SettlementEngine;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * A seller who was paid by a payout is not paid the same earning again by a settlement (E-17.2, d:241).
 *
 * The two channels draw on one ledger. A settlement looked at sales alone, so a shop that had earned 400 and been sent 300 of it was settled 400 more; and the
 * credit that gives a failed transfer back was settled as income of its own, on top of the earning it had come out of.
 */
class ASettlementTakesOffWhatAPayoutTookTest extends TestCase
{
    use BuildsSellerLedgerWorld {
        createThePayoutRequestsTable as private;
    }
    use BuildsWalletAndVendorLedgerSchema;
    use WritesSellerLedger;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake();
        $this->buildVendorSettlementTables();
        $this->createThePayoutRequestsTable();
        $this->useDefaultCurrency('SAR');
    }

    /** @return iterable<string, array{bool, bool}> one currency to a settlement, and one chain to a balance */
    public static function switchPositions(): iterable
    {
        yield 'as shipped' => [false, false];
        yield 'a settlement in one currency' => [true, false];
        yield 'and the chains told apart' => [true, true];
    }

    private function turn(bool $oneCurrency, bool $chainsApart): void
    {
        config(['gcc.settlements.one_currency' => $oneCurrency, 'gcc.ledgers.keyed_by_entity_and_currency' => $chainsApart]);
    }

    #[DataProvider('switchPositions')]
    public function test_money_a_payout_holds_or_has_sent_is_taken_off(bool $oneCurrency, bool $chainsApart): void
    {
        $this->turn($oneCurrency, $chainsApart);
        $this->earning(400);
        $payout = $this->askFor(300);

        $settlement = $this->engine()->calculate(sellerId: self::SELLER);

        $this->assertSame(100.0, (float) $settlement->net_amount);
        $this->assertSame([400.0, 300.0, 2], [(float) $settlement->total_credits, (float) $settlement->total_debits, $settlement->entry_count]);

        $this->pay($settlement);

        $this->assertSame(VendorLedgerEntry::STATUS_RESERVED, $this->reserveOf($payout)->status, 'a payout still on its way is not sent because a settlement was');
        $this->assertSame(0.0, $this->withdrawable());
        $this->assertTrue($this->send($payout));
        $this->assertSame(0.0, $this->withdrawable());
        $this->assertNull($this->engine()->calculate(sellerId: self::SELLER), 'and there is nothing more to settle');
    }

    #[DataProvider('switchPositions')]
    public function test_a_payout_already_sent_is_taken_off(bool $oneCurrency, bool $chainsApart): void
    {
        $this->turn($oneCurrency, $chainsApart);
        $this->earning(400);
        $this->assertTrue($this->send($this->askFor(300)));

        $this->assertSame(100.0, (float) $this->engine()->calculate(sellerId: self::SELLER)->net_amount);
    }

    /** @return iterable<string, array{bool, bool, string}> */
    public static function waysMoneyComesBack(): iterable
    {
        foreach (self::switchPositions() as $name => $position) {
            yield "refused, {$name}" => [...$position, 'refused'];
            yield "returned by the bank, {$name}" => [...$position, 'returned'];
        }
    }

    #[DataProvider('waysMoneyComesBack')]
    public function test_a_payout_that_came_back_is_neither_income_nor_a_charge(bool $oneCurrency, bool $chainsApart, string $how): void
    {
        $this->turn($oneCurrency, $chainsApart);
        $earning = $this->earning(400);
        $this->giveBack($this->askFor(300), how: $how);

        $settlement = $this->engine()->calculate(sellerId: self::SELLER);

        $this->assertSame([400.0, 1], [(float) $settlement->net_amount, $settlement->entry_count]);
        $this->assertSame([$earning->id], $this->entriesClaimedBy($settlement->id));

        $this->pay($settlement);
        $this->assertSame(0.0, $this->withdrawable());
    }

    #[DataProvider('waysMoneyComesBack')]
    public function test_a_payout_that_comes_back_after_it_was_taken_off_is_owed_again(bool $oneCurrency, bool $chainsApart, string $how): void
    {
        $this->turn($oneCurrency, $chainsApart);
        $this->earning(400);
        $payout = $this->askFor(300);
        $this->pay($this->engine()->calculate(sellerId: self::SELLER));

        $this->giveBack($payout, how: $how);

        $this->assertSame(300.0, $this->withdrawable());
        $settlement = $this->engine()->calculate(sellerId: self::SELLER);
        $this->assertSame(300.0, (float) $settlement->net_amount, 'the seller has been paid 100 of 400');
        $this->pay($settlement);
        $this->assertSame(0.0, $this->withdrawable());
        $this->assertNull($this->engine()->calculate(sellerId: self::SELLER));
    }

    #[DataProvider('switchPositions')]
    public function test_a_payout_of_everything_waits_for_the_next_earning(bool $oneCurrency, bool $chainsApart): void
    {
        $this->turn($oneCurrency, $chainsApart);
        $this->pay($this->settled(400));
        $this->assertSame(0.0, $this->withdrawable());

        $this->earning(300);
        $this->assertTrue($this->send($this->askFor(300)));
        $this->earning(50);

        $this->assertSame(50.0, (float) $this->engine()->calculate(sellerId: self::SELLER)->net_amount);
    }

    public function test_payouts_with_no_earning_beside_them_make_no_settlement(): void
    {
        $this->earning(400, changes: ['status' => VendorLedgerEntry::STATUS_PENDING]);
        $this->ledgerEntry(['entryType' => VendorLedgerEntry::TYPE_PAYOUT, 'debit' => 100.0, 'status' => VendorLedgerEntry::STATUS_PAID, 'referenceType' => PayoutService::REFERENCE_OF_AN_OLD_WITHDRAWAL, 'currency' => 'SAR']);

        $this->assertNull($this->engine()->calculate(sellerId: self::SELLER));
        $this->assertSame([], $this->engine()->waiting());
        $this->assertSame(0, VendorSettlement::query()->count());
    }

    #[DataProvider('switchPositions')]
    public function test_a_withdrawal_of_the_old_kind_is_taken_off(bool $oneCurrency, bool $chainsApart): void
    {
        $this->turn($oneCurrency, $chainsApart);
        $this->earning(400);
        $this->ledgerEntry(['entryType' => VendorLedgerEntry::TYPE_PAYOUT, 'debit' => 120.0, 'status' => VendorLedgerEntry::STATUS_PAID, 'referenceType' => PayoutService::REFERENCE_OF_AN_OLD_WITHDRAWAL, 'currency' => 'SAR']);

        $this->assertSame(280.0, (float) $this->engine()->calculate(sellerId: self::SELLER)->net_amount);
    }

    public function test_what_is_said_to_be_waiting_is_what_the_run_draws(): void
    {
        $this->turn(oneCurrency: true, chainsApart: false);
        $this->earning(400);
        $this->send($this->askFor(300));

        [$line] = $this->engine()->waiting();

        $this->assertSame([2, 400.0, 300.0, 100.0], [$line['entries'], $line['credits'], $line['debits'], $line['net']]);
        $this->assertSame(100.0, (float) $this->engine()->calculate(sellerId: self::SELLER)->net_amount);
    }

    public function test_a_payout_of_dinars_is_taken_off_the_settlement_of_dinars(): void
    {
        $this->turn(oneCurrency: true, chainsApart: true);
        $this->createTheCommissionLedgerTable();
        $this->earning(400);
        $this->earning(12.345, 'KWD');
        $this->recordTheCommissionOf(self::SELLER, orderId: 1, orderLine: 2, currency: 'KWD', sale: 12.345, commission: 0);
        $this->assertTrue(app(PayoutService::class)->requestPayout(sellerId: self::SELLER, amount: 5, account: 'KWD')['ok']);

        $settled = collect($this->engine()->calculateEachCurrency(sellerId: self::SELLER))
            ->mapWithKeys(static fn (VendorSettlement $settlement): array => [$settlement->currency => (float) $settlement->net_amount])
            ->sortKeys();

        $this->assertSame(['KWD' => 7.345, 'SAR' => 400.0], $settled->all());
    }

    /** Whatever order the two channels are used in, the seller is sent what was earned and no more. */
    public function test_the_two_channels_together_pay_what_was_earned(): void
    {
        $this->earning(400);
        $sent = 0.0;

        $first = $this->askFor(150);
        $settlement = $this->engine()->calculate(sellerId: self::SELLER);
        $this->pay($settlement);
        $sent += (float) $settlement->net_amount;
        $this->giveBack($first, how: 'returned');

        $second = $this->askFor(90);
        $this->assertTrue($this->send($second));
        $sent += 90;

        $this->earning(60);
        $settlement = $this->engine()->calculate(sellerId: self::SELLER);
        $this->pay($settlement);
        $sent += (float) $settlement->net_amount;

        $this->assertSame(460.0, $sent);
        $this->assertSame(0.0, $this->withdrawable());
    }

    private function engine(): SettlementEngine
    {
        return app(SettlementEngine::class);
    }

    private function settled(float $amount): VendorSettlement
    {
        $this->earning($amount);

        return $this->engine()->calculate(sellerId: self::SELLER);
    }

    private function pay(VendorSettlement $settlement): void
    {
        $this->assertTrue($this->engine()->approve($settlement, approvedBy: 3));
        $this->assertTrue($this->engine()->markPaid($settlement->fresh(), payoutReference: 'BANK', paidBy: 4));
    }

    private function askFor(float $amount): VendorPayoutRequest
    {
        $answer = app(PayoutService::class)->requestPayout(sellerId: self::SELLER, amount: $amount);
        $this->assertTrue($answer['ok'], json_encode($answer));

        return $answer['request'];
    }

    private function send(VendorPayoutRequest $payout): bool
    {
        $payouts = app(PayoutService::class);

        return $payouts->review(request: $payout, approve: true, reviewer: 5) && $payouts->markPaid(request: $payout);
    }

    private function giveBack(VendorPayoutRequest $payout, string $how): void
    {
        $this->assertTrue($how === 'refused'
            ? app(PayoutService::class)->releaseReservation(request: $payout, toStatus: VendorPayoutRequest::STATUS_REJECTED)
            : $this->send($payout) && app(PayoutService::class)->markFailed($payout, 'the bank returned it'));
    }

    private function reserveOf(VendorPayoutRequest $payout): VendorLedgerEntry
    {
        return VendorLedgerEntry::query()->findOrFail($payout->reserve_entry_id);
    }

    private function withdrawable(): float
    {
        return app(VendorLedger::class)->withdrawable(sellerId: self::SELLER);
    }
}
