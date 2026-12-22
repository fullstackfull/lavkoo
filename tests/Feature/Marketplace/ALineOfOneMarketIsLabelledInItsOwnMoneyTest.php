<?php

namespace Tests\Feature\Marketplace;

use App\Models\VendorLedgerEntry;
use App\Services\Storefront\StorefrontCurrency;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\TestCase;

/**
 * What money an order line's three money rows are in (criterion D, "orders, order lines and money rows store the currency code in force at
 * placement").
 *
 * One line of one order writes THREE rows that each carry a currency: the commission snapshot (`order_item_commissions.currency`) and the
 * seller's two ledger entries, the earning and the commission charged against it. All three read the PLATFORM's default currency setting --
 * the snapshot directly, the two entries through `VendorLedger::baseCurrency()`.
 *
 * **A CORRECTION, and it is why this file is a pin and not a repair.** The tracker's criterion D says this snapshot "writes the system default
 * over an amount in the storefront's currency". Measured, it does not: `system_default_currency` is one of
 * `StorefrontCurrency::CURRENCY_SETTINGS`, so `getWebConfig()` answers it with the SERVED storefront's own currency, and a line sold on the
 * Kuwaiti storefront is already labelled KWD by all three rows. The first version of this work "fixed" that, and the mutation proving the fix
 * came back green with the production change reverted -- which is what a repair of something that is not broken looks like. The cases below
 * are therefore the measurement that was missing (nothing asserted any of the three labels before), not a change of behaviour.
 *
 * **What WAS wrong, narrowly.** The snapshot fell back to `session('currency_code')` -- the money the CUSTOMER happened to be browsing in --
 * whenever the default currency row could not be found, while the two ledger entries answered null in that case. So a line could be stored
 * saying USD over an amount in riyals, which is the defect `VendorLedger::baseCurrency()` records having fixed on the ledger's side, where a
 * payout reads the entry's code. The three now read ONE answer, `StorefrontCurrency::purchaseCurrencyCode()`, asked once per line and handed
 * to all three writes -- the shape the company beside it already had, and for the same reason: the commission charged on a line and the
 * earning it is charged against must not carry two different currencies.
 *
 * **The teeth, including the check that came back inert.** Reverting the production change reddens exactly one case, the browsing-currency
 * one, which is the one thing that changed. The five measurement cases cannot be reddened by a single mutation and say so here rather than
 * pretending otherwise: TWO independent mechanisms deliver the market's code to these rows -- `purchaseCurrencyCode()`, which reads the
 * storefront's configured currency, and `getWebConfig()`'s override of `system_default_currency`, which this method's fallback reads -- so
 * taking `system_default_currency` out of `StorefrontCurrency::CURRENCY_SETTINGS` leaves every case green, as does making
 * `purchaseCurrencyCode()` ignore the market. Both were tried. What these cases do catch is the market's money failing to reach the rows at
 * all: both mechanisms rest on the storefront being resolved, which the last two cases drive from opposite ends.
 *
 * ## What each case is for
 *
 * The dormancy is pinned first and is where this ships: with `gcc.storefronts.currency.enabled` off, every row carries the platform's own
 * code exactly as before, even on a Kuwaiti storefront. Then the Kuwaiti line, which is the requirement. Then the two controls that stop
 * either half passing for the wrong reason -- the default storefront, which must not move, and a market whose currency row is not active,
 * where the platform's settings stand and the label must follow them rather than the market's name. The last case asks the invariant
 * directly: whatever the answer, the three rows of one line agree.
 */
class ALineOfOneMarketIsLabelledInItsOwnMoneyTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use BuildsStorefrontMoneyWorld;

    private const SELLER = 7;

    private const ORDER = 501;

    private const ORDER_LINE = 901;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerLedgerWorld();

        // Second, because it rebuilds `currencies` and `business_settings` with the six markets' currency rows and the platform's own
        // default among them. The ledger world's own two rows are the same facts for one currency.
        $this->buildStorefrontMoneyWorld();

        DB::table('sellers')->insert(['id' => self::SELLER, 'status' => 'approved']);
        $this->orderStampedWith(orderId: self::ORDER, company: null);
    }

    protected function tearDown(): void
    {
        $this->dropStorefrontMoneyWorld();
        $this->tearDownSellerLedgerWorld();

        parent::tearDown();
    }

    public function test_as_it_ships_a_kuwaiti_line_carries_the_platforms_own_currency(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);

        $this->inStorefront('KW', fn (): null => $this->earnOnOrderLine(amount: 100, commission: 10));

        $this->assertSame('SAR', $this->currencyOfTheSnapshot(), 'with the switch off the snapshot reads the platform setting, as it always did');
        $this->assertSame(['SAR', 'SAR'], $this->currenciesOnTheLedger(), 'and so do the earning and the commission charged on it');
    }

    public function test_a_line_sold_on_a_market_that_trades_in_its_own_money_is_labelled_in_that_money(): void
    {
        $this->inStorefront('KW', fn (): null => $this->earnOnOrderLine(amount: 100, commission: 10));

        $this->assertSame('KWD', $this->currencyOfTheSnapshot(), 'the line is priced in dinars, so the commission snapshot is in dinars');
        $this->assertSame(['KWD', 'KWD'], $this->currenciesOnTheLedger(), 'and the seller is credited and charged in the money the sale was made in');
    }

    public function test_the_default_storefront_is_unchanged_with_the_switch_on(): void
    {
        $this->inStorefront('SA', fn (): null => $this->earnOnOrderLine(amount: 100, commission: 10));

        $this->assertSame('SAR', $this->currencyOfTheSnapshot(), 'the default storefront is the platform, and its money is the platform setting');
        $this->assertSame(['SAR', 'SAR'], $this->currenciesOnTheLedger());
    }

    /**
     * A storefront whose currency the platform has switched OFF trades in the platform's money, and the label has to follow the money and
     * not the storefront's name: a row saying KWD over an amount in riyals is the same defect in the other direction.
     */
    public function test_a_market_whose_currency_is_not_active_is_labelled_in_the_platforms_money(): void
    {
        DB::table('currencies')->where('code', 'KWD')->update(['status' => 0]);

        $this->inStorefront('KW', fn (): null => $this->earnOnOrderLine(amount: 100, commission: 10));

        $this->assertNull(
            $this->inStorefront('KW', fn (): ?string => app(StorefrontCurrency::class)->currencyCodeInForce()),
            'the premise of this case: with its currency inactive the storefront has no money of its own in force',
        );
        $this->assertSame('SAR', $this->currencyOfTheSnapshot());
        $this->assertSame(['SAR', 'SAR'], $this->currenciesOnTheLedger());
    }

    /**
     * The invariant, asked of the rows rather than of the setting: whatever each case above answers, one line's three rows never carry two
     * currencies between them. This is the case that a second reading of the setting -- in the snapshot, or in `baseCurrency()` for one of
     * the two entries -- makes fail, which is why the three are handed one value instead of asking three times.
     */
    public function test_the_three_rows_of_one_line_never_disagree(): void
    {
        foreach ([true, false] as $switch) {
            DB::table('order_item_commissions')->delete();
            DB::table('vendor_ledger_entries')->delete();
            config(['gcc.storefronts.currency.enabled' => $switch]);

            $this->inStorefront('KW', fn (): null => $this->earnOnOrderLine(amount: 100, commission: 10));

            $this->assertCount(
                1,
                array_unique([$this->currencyOfTheSnapshot(), ...$this->currenciesOnTheLedger()]),
                'with the switch ' . ($switch ? 'on' : 'off') . ' the snapshot, the earning and the commission charge carry one currency',
            );
        }
    }

    /**
     * The defect this file does repair: with the platform's default currency row unfindable, the snapshot took the currency the CUSTOMER was
     * browsing in and the two ledger entries took none, so one line's rows disagreed and one of them named money the amount is not in.
     */
    public function test_a_line_is_never_labelled_with_the_money_the_customer_was_browsing_in(): void
    {
        DB::table('business_settings')->where('type', 'system_default_currency')->update(['value' => '0']);
        clearWebConfigCacheKeys();
        session(['currency_code' => 'USD']);

        $this->earnOnOrderLine(amount: 100, commission: 10);

        $this->assertNull($this->currencyOfTheSnapshot(), 'an unknown currency reads as unknown, not as the money of whoever was looking');
        $this->assertSame([null, null], $this->currenciesOnTheLedger(), 'which is the answer the ledger already gave');
    }

    /**
     * A line is not always written while its order's storefront is being served, and then only the order still says what its figures are counted in. The
     * snapshot asked it and the two ledger entries did not, so a seller was owed riyals for a sale in dinars, to a fourth decimal no dinar has (d:146).
     */
    public function test_a_line_written_outside_its_storefront_is_in_the_money_its_order_records(): void
    {
        (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        DB::table('orders')->where('id', self::ORDER)->update(['storefront_country' => 'KW', 'currency_code' => 'KWD', 'currency_rate' => 1]);

        $this->earnOnOrderLine(amount: 12.22, commission: 0.9165);

        $this->assertSame('KWD', $this->currencyOfTheSnapshot(), 'the snapshot reads the order, as it did');
        $this->assertSame(['KWD', 'KWD'], $this->currenciesOnTheLedger(), 'and so do the earning and the commission charged on it');
        $this->assertEquals(
            [12.22, 0.917],
            [DB::table('vendor_ledger_entries')->sum('credit'), DB::table('vendor_ledger_entries')->sum('debit')],
            'in whole coins of that money',
        );
    }

    /** The seller's side of one order line, written by the real path: OrderManager::recordOrderItemCommission. */
    private function earnOnOrderLine(float $amount, float $commission): null
    {
        // No commission_rules table, so CommissionEngine falls back to the store's own legacy percentage.
        DB::table('business_settings')->updateOrInsert(
            ['type' => 'sales_commission'],
            ['value' => (string) ($amount > 0 ? round($commission / $amount * 100, 4) : 0)],
        );

        OrderManager::recordOrderItemCommission(
            orderId: self::ORDER,
            orderDetailsId: self::ORDER_LINE,
            cartItem: ['product_id' => 1, 'seller_id' => self::SELLER, 'seller_is' => 'seller'],
            product: ['id' => 1, 'category_id' => null],
            netLineAmount: $amount,
        );

        return null;
    }

    private function currencyOfTheSnapshot(): ?string
    {
        return DB::table('order_item_commissions')->where('order_details_id', self::ORDER_LINE)->value('currency');
    }

    /** @return list<?string> the currency of the earning and of the commission charged on it, in that order */
    private function currenciesOnTheLedger(): array
    {
        return DB::table('vendor_ledger_entries')
            ->whereIn('entry_type', [VendorLedgerEntry::TYPE_ORDER_EARNING, VendorLedgerEntry::TYPE_COMMISSION_CHARGE])
            ->orderBy('id')
            ->pluck('currency')
            ->all();
    }
}
