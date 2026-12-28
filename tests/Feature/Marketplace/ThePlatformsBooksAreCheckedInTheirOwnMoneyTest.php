<?php

namespace Tests\Feature\Marketplace;

use App\Models\OrderItemCommission;
use App\Models\VendorLedgerEntry;
use App\Models\VendorSettlement;
use App\Services\Marketplace\PairsOfTheBooks;
use App\Services\Marketplace\ReconciliationService;
use App\Services\Marketplace\SettlementEngine;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * The checks the platform runs over its own seller books, for books that are not all in riyals (d:146, E-17).
 *
 * The monitor rounded both sides of every comparison to two decimals and then allowed a cent between them, so a dinar account could be out by ten fils and be
 * reported as reconciled. It compared one sum over every currency with another, and a commission of dinars charged as riyals left the two sums equal. And
 * once a seller's money is kept in a balance per currency, it held the last balance of one of them against everything the seller earned, which reports a
 * discrepancy on every healthy ledger.
 */
class ThePlatformsBooksAreCheckedInTheirOwnMoneyTest extends TestCase
{
    use BuildsWalletAndVendorLedgerSchema;
    use WritesSellerLedger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildRefundReversalTables();
        $this->useDefaultCurrency(code: 'SAR');
    }

    public function test_a_balance_in_dinars_that_is_out_by_a_fils_is_found(): void
    {
        $this->sell(currency: 'KWD', sale: 12.22, commission: 0.917);
        $this->assertSame([], $this->check('ledger_running_balance'));

        $this->theLastBalanceWasWrittenAs(11.302);

        $this->assertSame(
            [['ref' => 'seller 7 (seller)', 'expected' => 11.303, 'actual' => 11.302, 'delta' => -0.001]],
            $this->check('ledger_running_balance'),
        );
    }

    /** A cent of slack is what the fourth decimals of a riyal account need, and it hides no riyal: a difference of two halalas was found and is. */
    public function test_a_balance_in_riyals_is_checked_as_it_was(): void
    {
        $this->sell(currency: 'SAR', sale: 100.55, commission: 7.5413);
        $this->sell(currency: null, sale: 98.4, commission: 7.38);

        $this->theLastBalanceWasWrittenAs(184.0337);
        $this->assertSame([], $this->check('ledger_running_balance'), 'half a halala is rounding');

        $this->theLastBalanceWasWrittenAs(184.05);
        $this->assertSame(
            [['ref' => 'seller 7 (seller)', 'expected' => 184.03, 'actual' => 184.05, 'delta' => 0.02]],
            $this->check('ledger_running_balance'),
        );
    }

    public function test_one_balance_over_two_currencies_is_held_against_both_while_it_runs_over_both(): void
    {
        $this->sell(currency: 'SAR', sale: 98.4, commission: 7.38);
        $this->sell(currency: 'KWD', sale: 12.22, commission: 0.917);

        $this->assertSame([], $this->check('ledger_running_balance'));
    }

    public function test_balances_that_are_kept_apart_are_each_held_against_their_own_entries(): void
    {
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);
        $this->sell(currency: null, sale: 100.55, commission: 7.5413);
        $this->sell(currency: 'SAR', sale: 98.4, commission: 7.38);
        $this->sell(currency: 'KWD', sale: 12.22, commission: 0.917);
        $this->sell(currency: 'KWD', sale: 12.22, commission: 0.917, company: 12);
        $this->withoutACurrency(VendorLedgerEntry::query()->oldest('id')->firstOrFail());

        $this->assertSame([], $this->check('ledger_running_balance'));
        $this->assertSame(3, app(ReconciliationService::class)->ledgerRunningBalanceIntegrity()['checked'], 'riyals, dinars, and the dinars of another company');

        $this->theLastBalanceWasWrittenAs(11.302);

        $this->assertSame(
            [['ref' => 'seller 7 (seller), currency KWD and selling company 12', 'expected' => 11.303, 'actual' => 11.302, 'delta' => -0.001]],
            $this->check('ledger_running_balance'),
        );
    }

    /** One total against another said nothing here: 7.38 riyals and 0.917 dinars are "8.297" on both sides, whichever currency the second was charged in. */
    public function test_a_commission_charged_in_another_currency_than_its_sale_is_found(): void
    {
        $this->sell(currency: 'SAR', sale: 98.4, commission: 7.38);
        $this->sell(currency: 'KWD', sale: 12.22, commission: 0.917);
        $this->assertSame([], $this->check('commission_snapshot_vs_ledger'));

        VendorLedgerEntry::where(['entry_type' => VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 'currency' => 'KWD'])->update(['currency' => 'SAR']);

        $this->assertEqualsCanonicalizing([
            ['ref' => 'all commission KWD', 'expected' => 0.917, 'actual' => 0.0, 'delta' => -0.917],
            ['ref' => 'all commission SAR', 'expected' => 7.38, 'actual' => 8.3, 'delta' => 0.92],
        ], $this->check('commission_snapshot_vs_ledger'));
    }

    /**
     * The ledger once labelled a charge with the money its customer was browsing in, and its snapshot with the store's own. The two are one commission, whether
     * or not another seller sells in that currency.
     */
    public function test_an_old_label_over_riyals_is_no_difference(): void
    {
        $this->sell(currency: 'SAR', sale: 98.4, commission: 7.38);
        VendorLedgerEntry::query()->update(['currency' => 'KWD']);
        $this->assertSame([], $this->check('commission_snapshot_vs_ledger'));

        $this->sell(currency: 'KWD', sale: 12.22, commission: 0.917, seller: self::ANOTHER_SELLER);
        $this->assertSame([], $this->check('commission_snapshot_vs_ledger'));
    }

    public function test_a_charge_that_is_missing_from_a_riyal_ledger_is_reported_as_it_was(): void
    {
        $this->sell(currency: 'SAR', sale: 100.55, commission: 7.5413);
        $this->sell(currency: null, sale: 98.4, commission: 7.38);
        VendorLedgerEntry::where(['entry_type' => VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 'debit' => 7.38])->delete();

        $this->assertSame(
            [['ref' => 'all commission', 'expected' => 14.92, 'actual' => 7.54, 'delta' => -7.38]],
            $this->check('commission_snapshot_vs_ledger'),
        );
    }

    public function test_a_settlement_in_dinars_is_held_to_the_fils_against_the_entries_it_claims(): void
    {
        $this->sell(currency: 'KWD', sale: 12.22, commission: 0.917);
        $settlement = $this->settle();
        $this->assertSame([], $this->check('settlement_integrity'));

        $settlement->forceFill(['net_amount' => 11.31])->save();

        $this->assertSame(
            [['ref' => 'settlement ' . $settlement->reference, 'expected' => 11.31, 'actual' => 11.303, 'delta' => -0.007]],
            $this->check('settlement_integrity'),
        );
    }

    public function test_a_settlement_in_riyals_is_held_to_the_cent_as_it_was(): void
    {
        $this->sell(currency: 'SAR', sale: 100.55, commission: 7.5413);
        $settlement = $this->settle();

        $settlement->forceFill(['net_amount' => 93.0137])->save();
        $this->assertSame([], $this->check('settlement_integrity'), 'half a halala is rounding');

        $settlement->forceFill(['net_amount' => 93.03])->save();
        $this->assertSame(
            [['ref' => 'settlement ' . $settlement->reference, 'expected' => 93.03, 'actual' => 93.01, 'delta' => -0.02]],
            $this->check('settlement_integrity'),
        );
    }

    /** The page reads the finds back out of the line they are named in: whose it is, where it is looked at, in which money. */
    public function test_a_difference_is_shown_with_its_settlement_and_its_own_money_and_before_what_agrees(): void
    {
        $this->sell(currency: 'KWD', sale: 12.345, commission: 1.042);
        $settlement = $this->settle();
        $settlement->forceFill(['net_amount' => 11.31])->save();

        $pairs = PairsOfTheBooks::of(checks: app(ReconciliationService::class)->run());

        $this->assertSame('settlement_integrity', $pairs[0]['key']);
        $this->assertSame(
            ['expected' => 11.31, 'actual' => 11.303, 'delta' => -0.007, 'whose' => $settlement->reference, 'currency' => 'KWD'],
            array_intersect_key($pairs[0]['differences'][0], array_flip(['expected', 'actual', 'delta', 'whose', 'currency'])),
        );
        $this->assertSame(route('admin.marketplace.settlements.show', $settlement->id), $pairs[0]['differences'][0]['address']);
        $this->assertSame([], array_merge(...array_column(array_slice($pairs, 1), 'differences')));
    }

    /** A sale as the order writer leaves it: the earning, the commission charged on it and the record of both. */
    private function sell(?string $currency, float $sale, float $commission, ?int $company = null, int $seller = self::SELLER): void
    {
        $line = OrderItemCommission::count() + 1;
        $ofThisSale = ['sellerId' => $seller, 'referenceId' => $line, 'legalEntityId' => $company];
        $this->earning(amount: $sale, currency: $currency, changes: $ofThisSale);
        $this->charge(amount: $commission, currency: $currency, changes: $ofThisSale);

        OrderItemCommission::create([
            'order_id' => $line, 'order_details_id' => $line, 'seller_id' => $seller, 'seller_is' => 'seller', 'currency' => $currency,
            'commissionable_amount' => $sale, 'commission_amount' => $commission, 'seller_net_amount' => round($sale - $commission, 4),
        ]);
    }

    private function settle(): VendorSettlement
    {
        return app(SettlementEngine::class)->calculateEachCurrency(sellerId: self::SELLER)[0];
    }

    private function theLastBalanceWasWrittenAs(float $balance): void
    {
        VendorLedgerEntry::query()->latest('id')->firstOrFail()->forceFill(['balance_after' => $balance])->save();
    }

    /** @return list<array<string, mixed>> what one check of the monitor found wrong */
    private function check(string $key): array
    {
        return collect(app(ReconciliationService::class)->run())->keyBy('key')[$key]['discrepancies'];
    }
}
