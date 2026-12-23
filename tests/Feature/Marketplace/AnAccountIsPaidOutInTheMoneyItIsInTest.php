<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Models\LegalEntity;
use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Services\Marketplace\PayoutService;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\TestCase;

/**
 * A seller is paid out in the currency their account is in (d:146, K-04).
 *
 * A payout was written in the store's own currency whatever the account held. A shop that sells only in Kuwait asked for its 11.303 dinars and the ledger
 * reserved 11.303 riyals against them: its account held two currencies from then on, its statement lost every total for it, and the request an administrator
 * was given to pay said riyals. Handing the money back, when the request was refused or the bank returned the transfer, wrote riyals again. The older
 * withdrawal, which an administrator settles by hand and the ledger mirrors, turned the same 11.303 dinars into 42.38 riyals at the store's rate.
 *
 * An account of two currencies has no one currency to be paid in. It is drawn in the store's own money, as it was, until its balances are told apart and the
 * seller names one (E-17.2, APayoutIsDrawnFromOneBalanceTest).
 */
class AnAccountIsPaidOutInTheMoneyItIsInTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use BuildsSellerWithdrawSchema;

    private const SELLER = 4;

    private const WITHDRAWAL = 11;

    /** What a sale left before and after its commission. */
    private const DINARS = ['KWD', 12.22, 0.917];

    private const RIYALS = ['SAR', 100.55, 7.5413];

    /** How many riyals the store counts for one unit of the money it stores its older amounts in. */
    private const RATE_OF_THE_RIYAL = 3.75;

    private const TABLES_OF_THE_BOOKS = ['vendor_ledger_entries', 'order_item_commissions', 'vendor_payout_requests', 'vendor_bank_change_logs'];

    private int $lines = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake();
        $this->buildSellerWithdrawSchema();
        $this->useMultiCurrency(defaultRate: self::RATE_OF_THE_RIYAL);
        DB::table('currencies')->update(['symbol' => 'SAR']);
        DB::table('currencies')->insert(['code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 0.31, 'created_at' => now(), 'updated_at' => now()]);
        $this->insertSeller(id: self::SELLER, token: 'seller-token');

        array_map(Schema::dropIfExists(...), self::TABLES_OF_THE_BOOKS);
        $this->createSellerLedgerTables();
        $this->createThePayoutRequestsTable();
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES_OF_THE_BOOKS);

        parent::tearDown();
    }

    public function test_dinars_are_asked_for_held_and_paid_as_dinars(): void
    {
        $this->earn(...self::DINARS);

        $payout = $this->askFor(11.303);

        $this->assertSame(['KWD', 11.303], [$payout->currency, (float) $payout->amount], 'the request an administrator is given to pay says what it is in');
        $this->assertEquals(['reserved' => -11.303, 'balance' => 0], $this->accountIn('KWD', 'reserved', 'balance'));

        $this->payouts()->review(request: $payout, approve: true, reviewer: 5);
        $this->assertTrue($this->payouts()->markPaid(request: $payout, paymentReference: 'TRF-1'));

        $this->assertEquals(['paid' => -11.303, 'withdrawable' => 0], $this->accountIn('KWD', 'paid', 'withdrawable'));
    }

    public function test_a_fils_more_than_the_account_holds_is_refused(): void
    {
        $this->earn(...self::DINARS);

        $this->assertSame(
            ['ok' => false, 'reason' => 'amount_exceeds_available_balance'],
            $this->payouts()->requestPayout(sellerId: self::SELLER, amount: 11.304),
        );
    }

    /** Nobody can be sent half a fils, and the books hold none. */
    public function test_a_payout_of_dinars_is_a_whole_number_of_coins(): void
    {
        $this->earn(...self::DINARS);

        $payout = $this->askFor(5.0004);

        $this->assertSame(5.0, (float) $payout->amount);
        $this->assertEquals(['withdrawable' => 6.303], $this->accountIn('KWD', 'withdrawable'));
    }

    /** @return iterable<string, array{callable(PayoutService, VendorPayoutRequest): bool}> */
    public static function waysThatMoneyComesBack(): iterable
    {
        yield 'the request is refused' => [static fn (PayoutService $payouts, VendorPayoutRequest $payout): bool => $payouts->releaseReservation(
            request: $payout,
            toStatus: VendorPayoutRequest::STATUS_REJECTED,
        )];
        yield 'the bank returns the transfer' => [static fn (PayoutService $payouts, VendorPayoutRequest $payout): bool => $payouts->review(
            request: $payout,
            approve: true,
            reviewer: 5,
        ) && $payouts->markPaid(request: $payout) && $payouts->markFailed($payout, 'the bank returned it')];
    }

    #[DataProvider('waysThatMoneyComesBack')]
    public function test_dinars_that_come_back_come_back_as_dinars(callable $comesBack): void
    {
        $this->earn(...self::DINARS);

        $this->assertTrue($comesBack($this->payouts(), $this->askFor(11.303)));

        $this->assertEquals(['balance' => 11.303, 'withdrawable' => 11.303], $this->accountIn('KWD', 'balance', 'withdrawable'));
    }

    /** The fourth decimal stays in the books of a riyal account, and a payout may draw it, as it could. */
    public function test_riyals_are_paid_out_as_they_were(): void
    {
        $this->earn(...self::RIYALS);

        $payout = $this->askFor(93.0087);

        $this->assertSame(['SAR', 93.0087], [$payout->currency, (float) $payout->amount]);
        $this->assertEquals(['reserved' => -93.0087, 'withdrawable' => 0], $this->accountIn('SAR', 'reserved', 'withdrawable'));
    }

    /**
     * The ledger once labelled its entries with the money the customer was browsing in. The commission of such a sale names the store's own, so what the seller
     * is owed is riyals, and the dinars on the label would be twelve times as much. That another shop does sell in dinars says nothing about this one.
     */
    public function test_an_old_label_over_riyals_is_paid_out_as_the_riyals_they_are(): void
    {
        $this->recordTheCommissionOf(self::SELLER + 1, orderId: 90, orderLine: 90, currency: 'KWD', sale: 12.22, commission: 0.917);
        $this->earn(...self::RIYALS);
        $this->labelEveryEntry('KWD');

        $this->assertSame('SAR', $this->askFor(43.0087)->currency);

        $this->earn('SAR', 98.4, 7.38);

        $this->assertSame('SAR', $this->askFor(141.02)->currency, 'one account, whose sales were labelled two ways');
        $this->assertEquals(0, $this->ledger()->withdrawable(sellerId: self::SELLER));
    }

    public function test_an_account_of_two_currencies_is_drawn_on_in_the_stores_own_as_it_was(): void
    {
        $this->earn(...self::RIYALS);
        $this->earn(...self::DINARS);

        $this->assertSame('SAR', $this->askFor(50)->currency);
        $this->assertNull($this->ledger()->currencyOfSeller(sellerId: self::SELLER));
    }

    /** @return iterable<string, array{callable(PayoutService, VendorPayoutRequest): mixed, float}> what became of the old payout, and what is left to draw */
    public static function payoutsOfBefore(): iterable
    {
        yield 'it was refused' => [static fn (PayoutService $payouts, VendorPayoutRequest $payout): bool => $payouts->releaseReservation(
            request: $payout,
            toStatus: VendorPayoutRequest::STATUS_REJECTED,
        ), 11.303];
        yield 'it was paid' => [static fn (PayoutService $payouts, VendorPayoutRequest $payout): bool => $payouts->review(
            request: $payout,
            approve: true,
            reviewer: 5,
        ) && $payouts->markPaid(request: $payout), 6.303];
        yield 'the bank returned it' => [static fn (PayoutService $payouts, VendorPayoutRequest $payout): bool => $payouts->review(
            request: $payout,
            approve: true,
            reviewer: 5,
        ) && $payouts->markPaid(request: $payout) && $payouts->markFailed($payout, 'the bank returned it'), 11.303];
        yield 'it still waits' => [static fn (): bool => true, 6.303];
    }

    /**
     * Payouts were written in riyals whatever they were drawn on, and such rows stand on the accounts of shops that sell only in dinars. They are no money of
     * another currency: read by their label they made the account two, closed the seller's payout form and sent the next payout out as riyals again.
     */
    #[DataProvider('payoutsOfBefore')]
    public function test_a_payout_of_before_does_not_make_an_account_of_dinars_two(callable $whatBecameOfIt, float $left): void
    {
        $this->earn(...self::DINARS);
        $old = $this->aPayoutOfBefore(5);

        $this->assertTrue($whatBecameOfIt($this->payouts(), $old));

        $account = $this->ledger()->account(sellerId: self::SELLER);
        $this->assertSame(['KWD'], array_keys($account));
        $this->assertSame([$left, $left], [$account['KWD']['withdrawable'], $this->ledger()->withdrawable(sellerId: self::SELLER)]);
        $this->assertSame('KWD', $this->askFor(6.303)->currency, 'and the next payout is in the money of the account');
    }

    /** Where riyals were earned as well, whose riyals a payout took is not known, and the account is of two currencies as it was. */
    public function test_a_payout_of_before_is_riyals_where_riyals_were_earned(): void
    {
        $this->earn(...self::DINARS);
        $this->earn(...self::RIYALS);
        $this->aPayoutOfBefore(5);

        $this->assertSame(
            ['KWD' => 11.303, 'SAR' => 88.0087],
            array_map(static fn (array $held): float => $held['balance'], $this->ledger()->account(sellerId: self::SELLER)),
        );
    }

    /** The older withdrawal was converted into riyals when it was written: what stands on the ledger is not the number of dinars that left. */
    public function test_a_withdrawal_that_was_converted_into_riyals_stays_riyals(): void
    {
        $this->earn(...self::DINARS);
        $this->ledger()->record(
            sellerId: self::SELLER,
            entryType: VendorLedgerEntry::TYPE_PAYOUT,
            debit: 42.38,
            status: VendorLedgerEntry::STATUS_PAID,
            referenceType: 'legacy_withdraw',
            referenceId: self::WITHDRAWAL,
            currency: 'SAR',
        );

        $this->assertSame(
            ['KWD' => 11.303, 'SAR' => -42.38],
            array_map(static fn (array $held): float => $held['balance'], $this->ledger()->account(sellerId: self::SELLER)),
        );
    }

    /** An installation that has not said what its money is labels no entry, and a payout is no exception: an empty label is not a currency. */
    public function test_a_store_with_no_currency_of_its_own_is_drawn_on_under_no_name_as_it_was(): void
    {
        $this->setBusinessSetting('system_default_currency', '0');
        $this->earn(null, 100.55, 7.5413);

        $payout = $this->askFor(93.0087);

        $this->assertSame([null, null], [$payout->currency, VendorLedgerEntry::find($payout->reserve_entry_id)->currency]);
    }

    /** @return iterable<string, array{0: list<array{string, float, float}>, 1: float, 2: string, 3: float, 4?: string}> */
    public static function withdrawalsSettledByHand(): iterable
    {
        yield 'an account in dinars, whose amounts are stored as they are' => [[self::DINARS], 11.303, 'KWD', 11.303];
        yield 'an account in riyals, converted from what the store counts in' => [[self::RIYALS], 24.8, 'SAR', 93.0];
        yield 'riyals under an old label, as before' => [[self::RIYALS], 24.8, 'SAR', 93.0, 'KWD'];
        yield 'an account in both, as before' => [[self::RIYALS, self::DINARS], 24.8, 'SAR', 93.0];
        yield 'an account with nothing on it, as before' => [[], 24.8, 'SAR', 93.0];
    }

    /** @param list<array{string, float, float}> $sales */
    #[DataProvider('withdrawalsSettledByHand')]
    public function test_a_withdrawal_settled_by_hand_is_on_the_account_in_its_own_money(
        array $sales,
        float $asked,
        string $currency,
        float $debit,
        ?string $label = null,
    ): void {
        foreach ($sales as $sale) {
            $this->earn(...$sale);
        }
        if ($label !== null) {
            $this->labelEveryEntry($label);
        }
        $this->insertWallet(sellerId: self::SELLER, totalEarning: 0, pendingWithdraw: $asked);
        $this->insertRequest(id: self::WITHDRAWAL, sellerId: self::SELLER, amount: $asked, approved: 0);

        $this->approveTheWithdrawal();

        $entry = VendorLedgerEntry::where('reference_type', 'legacy_withdraw')->sole();
        $this->assertSame([$currency, $debit], [$entry->currency, (float) $entry->debit]);
        $this->assertEquals($asked, DB::table('seller_wallets')->where('seller_id', self::SELLER)->value('withdrawn'), 'the wallet moved what it always moved');
    }

    /** Nobody can say which of two balances an old withdrawal takes, so none is paid out of either while they are told apart. Its denial gives the wallet back what it held. */
    public function test_an_old_withdrawal_of_two_balances_told_apart_can_be_denied_and_not_paid(): void
    {
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);
        $this->earn(...self::RIYALS);
        $this->earn(...self::DINARS);
        $this->insertWallet(sellerId: self::SELLER, totalEarning: 0, pendingWithdraw: 24.8);
        $this->insertRequest(id: self::WITHDRAWAL, sellerId: self::SELLER, amount: 24.8, approved: 0);

        $this->approveTheWithdrawal();

        $this->assertSame(0, VendorLedgerEntry::where('reference_type', 'legacy_withdraw')->count());
        $this->assertEquals([24.8, 0, 0], $this->pendingWithdrawnAndEarned());
        $this->assertEquals(0, DB::table('withdraw_requests')->where('id', self::WITHDRAWAL)->value('approved'));

        $this->approveTheWithdrawal(decision: 2);

        $this->assertEquals([0, 0, 24.8], $this->pendingWithdrawnAndEarned());
    }

    /** The wallet and the ledger move together: an entry that cannot be written leaves the request waiting and the wallet as it was. */
    public function test_an_old_withdrawal_whose_entry_cannot_be_written_moves_no_wallet(): void
    {
        $this->earn(...self::RIYALS);
        $this->insertWallet(sellerId: self::SELLER, totalEarning: 0, pendingWithdraw: 24.8);
        $this->insertRequest(id: self::WITHDRAWAL, sellerId: self::SELLER, amount: 24.8, approved: 0);
        Schema::table('vendor_ledger_entries', static fn (Blueprint $table) => $table->dropColumn('description'));

        try {
            $this->approveTheWithdrawal();
            $this->fail('the decision stood without its entry');
        } catch (QueryException) {
            $this->assertEquals([24.8, 0, 0], $this->pendingWithdrawnAndEarned());
            $this->assertEquals(0, DB::table('withdraw_requests')->where('id', self::WITHDRAWAL)->value('approved'));
        }
    }

    /** What the default store sold before companies were registered, and what is paid out of it now, stand in one balance: that store's company's. */
    public function test_an_old_withdrawal_is_taken_from_the_default_stores_balance(): void
    {
        $this->earn(...self::RIYALS);
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        (require database_path('migrations/2026_11_27_100300_add_legal_entity_to_vendor_ledger_entries_table.php'))->up();
        $this->turnSellingCompaniesOn();
        $company = LegalEntity::query()->create(['country' => 'SA', 'legal_name' => 'Lavkoo Riyadh', 'status' => 1])->id;
        app(LegalEntityRegistry::class)->flush();
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);
        $held = $this->ledger()->withdrawable(sellerId: self::SELLER);
        $this->insertWallet(sellerId: self::SELLER, totalEarning: 0, pendingWithdraw: 24.8);
        $this->insertRequest(id: self::WITHDRAWAL, sellerId: self::SELLER, amount: 24.8, approved: 0);

        $this->approveTheWithdrawal();

        $entry = VendorLedgerEntry::where('reference_type', 'legacy_withdraw')->sole();
        $this->assertSame($company, (int) $entry->legal_entity_id);
        [$balance] = array_values($this->payouts()->accountsOf(sellerId: self::SELLER));
        $this->assertSame(['SAR-' . $company, 'Lavkoo Riyadh'], [$balance['key'], $balance['company']]);
        $this->assertEqualsWithDelta($held - (float) $entry->debit, $balance['withdrawable'], 0.001);
        Schema::dropIfExists('legal_entities');
    }

    /** @return list<float> */
    private function pendingWithdrawnAndEarned(): array
    {
        $wallet = DB::table('seller_wallets')->where('seller_id', self::SELLER)->first();

        return [(float) $wallet->pending_withdraw, (float) $wallet->withdrawn, (float) $wallet->total_earning];
    }

    /** One sale as the checkout leaves it, past the days a return may take: the record of its commission, its earning and the charge. */
    private function earn(?string $currency, float $sale, float $commission): void
    {
        $line = ++$this->lines;
        $this->recordTheCommissionOf(self::SELLER, orderId: $line, orderLine: $line, currency: $currency, sale: $sale, commission: $commission);

        foreach ([[VendorLedgerEntry::TYPE_ORDER_EARNING, $sale, 0.0], [VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 0.0, $commission]] as [$type, $credit, $debit]) {
            $this->ledger()->record(
                sellerId: self::SELLER,
                entryType: $type,
                credit: $credit,
                debit: $debit,
                status: VendorLedgerEntry::STATUS_AVAILABLE,
                referenceType: 'order_details',
                referenceId: $line,
                currency: $currency,
            );
        }
    }

    /** A payout as it was written before: the store's own money on the request and on the entry that reserves it. */
    private function aPayoutOfBefore(float $amount): VendorPayoutRequest
    {
        $payout = $this->askFor($amount);
        VendorLedgerEntry::whereKey($payout->reserve_entry_id)->update(['currency' => 'SAR']);
        $payout->forceFill(['currency' => 'SAR'])->save();

        return $payout;
    }

    private function labelEveryEntry(string $currency): void
    {
        DB::table('vendor_ledger_entries')->update(['currency' => $currency]);
    }

    private function askFor(float $amount): VendorPayoutRequest
    {
        $answer = $this->payouts()->requestPayout(sellerId: self::SELLER, amount: $amount);
        $this->assertTrue($answer['ok'], $answer['reason'] ?? '');

        return $answer['request'];
    }

    /** @return array<string, float> what the account holds, which has to be in this one currency and in no other */
    private function accountIn(string $currency, string ...$figures): array
    {
        $account = $this->ledger()->balancesByCurrency(sellerId: self::SELLER);
        $this->assertSame([$currency], array_keys($account));

        return array_intersect_key($account[$currency], array_flip($figures));
    }

    private function approveTheWithdrawal(int $decision = 1): void
    {
        $request = Request::create('/admin/vendors/withdraw-status/' . self::WITHDRAWAL, 'POST', ['approved' => $decision, 'note' => 'paid by bank transfer']);
        app()->instance('request', $request);

        app(VendorController::class)->withdrawStatus($request, self::WITHDRAWAL);
    }

    private function payouts(): PayoutService
    {
        return app(PayoutService::class);
    }
}
