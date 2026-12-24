<?php

namespace Tests\Feature\Marketplace;

use App\Services\Marketplace\ReconciliationService;
use App\Services\Storefront\SmallestUnit;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\TestCase;

/**
 * The seller's side of the money reconciliation (m:882): two amounts are the same when no whole coin of their own currency lies between them, so a difference
 * a riyal could not show is still a difference in dinars, and one currency never covers for another.
 */
class ADifferenceIsMoneyInItsOwnCurrencyTest extends TestCase
{
    use BuildsWalletAndVendorLedgerSchema;

    private const SELLER = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildRefundReversalTables();
        DB::table('currencies')->insert(['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]);
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '1']);
    }

    /** @return array<string, array{0: float, 1: float, 2: string, 3: int}> */
    public static function amountsAndTheCoinsBetweenThem(): array
    {
        return [
            'one fils of a dinar' => [1.251, 1.250, 'KWD', 1],
            'one halala of a riyal' => [1.26, 1.25, 'SAR', 1],
            'ten fils, which a riyal would call one' => [1.260, 1.250, 'BHD', 10],
            'half a coin is how a tax is split and is the same money' => [1.2505, 1.250, 'OMR', 0],
            'more than half a coin is a coin' => [1.2506, 1.250, 'OMR', 1],
            'a thousandth of a riyal is less than any coin it has' => [1.251, 1.250, 'SAR', 0],
            'what a float leaves behind' => [0.1 + 0.2, 0.3, 'KWD', 0],
            'less is negative' => [1.249, 1.250, 'KWD', -1],
        ];
    }

    #[DataProvider('amountsAndTheCoinsBetweenThem')]
    public function test_the_coins_between_two_amounts_are_the_coins_of_their_currency(float $amount, float $against, string $currency, int $coins): void
    {
        $this->assertSame($coins, app(SmallestUnit::class)->between(amount: $amount, against: $against, currencyCode: $currency));
    }

    public function test_a_ledger_that_agrees_with_itself_has_nothing_to_report(): void
    {
        $this->aSale(currency: 'KWD', net: 10.125, commission: 1.125, balance: 9);

        $this->assertSame([], $this->discrepancies());
    }

    public function test_a_commission_charged_five_fils_short_is_found(): void
    {
        $this->aSale(currency: 'KWD', net: 10.125, commission: 1.125, balance: 9.005, charged: 1.12);

        $found = $this->discrepancies()['commission_snapshot_vs_ledger'];

        $this->assertCount(1, $found);
        $this->assertEqualsWithDelta(0.005, abs($found[0]['delta']), 0.0000001);
    }

    public function test_a_commission_short_in_dinars_is_not_covered_by_one_over_in_riyals(): void
    {
        $this->aSale(currency: 'KWD', net: 10, commission: 1, balance: 9.5, charged: 0.5);
        $this->aSale(currency: 'SAR', net: 100, commission: 10, balance: 99, charged: 10.5);

        $found = $this->discrepancies()['commission_snapshot_vs_ledger'];

        $this->assertSame(['all commission KWD', 'all commission SAR'], collect($found)->pluck('ref')->sort()->values()->all());
        $this->assertEqualsWithDelta(0.5, abs($found[0]['delta']), 0.0000001);
        $this->assertEqualsWithDelta(0.5, abs($found[1]['delta']), 0.0000001);
    }

    public function test_a_running_balance_five_fils_away_from_its_entries_is_found(): void
    {
        $this->aSale(currency: 'KWD', net: 10.125, commission: 1.125, balance: 9.005);

        $this->assertCount(1, $this->discrepancies()['ledger_running_balance']);
    }

    public function test_a_settlement_five_fils_away_from_the_entries_it_claimed_is_found(): void
    {
        $this->aSale(currency: 'KWD', net: 10.125, commission: 1.125, balance: 9);
        DB::table('vendor_settlements')->insert(['id' => 1, 'reference' => 'ST-1', 'seller_id' => self::SELLER, 'net_amount' => 9.005, 'entry_count' => 2, 'currency' => 'KWD']);
        DB::table('vendor_ledger_entries')->update(['settlement_id' => 1]);

        $this->assertSame(['settlement ST-1'], array_column($this->discrepancies()['settlement_integrity'], 'ref'));
    }

    /** One line sold, with the snapshot of its commission, the earning and the charge; `$charged` is what the ledger took when it is not the same. */
    private function aSale(string $currency, float $net, float $commission, float $balance, ?float $charged = null): void
    {
        $line = (int) DB::table('order_item_commissions')->max('order_details_id') + 1;
        $row = ['seller_id' => self::SELLER, 'seller_is' => 'seller', 'currency' => $currency, 'created_at' => now(), 'updated_at' => now()];
        DB::table('order_item_commissions')->insert($row + [
            'order_id' => $line, 'order_details_id' => $line, 'commissionable_amount' => $net, 'commission_amount' => $commission, 'seller_net_amount' => $net - $commission,
        ]);
        $entry = $row + ['reference_type' => 'order_details', 'reference_id' => (string) $line, 'available_at' => now()];
        DB::table('vendor_ledger_entries')->insert($entry + ['entry_type' => 'order_earning', 'credit' => $net, 'debit' => 0, 'balance_after' => $net]);
        DB::table('vendor_ledger_entries')->insert($entry + ['entry_type' => 'commission_charge', 'credit' => 0, 'debit' => $charged ?? $commission, 'balance_after' => $balance]);
    }

    /** @return array<string, list<array<string, mixed>>> what each check of the monitor found, of those that found anything */
    private function discrepancies(): array
    {
        return array_filter(array_column(app(ReconciliationService::class)->run(), 'discrepancies', 'key'));
    }
}
