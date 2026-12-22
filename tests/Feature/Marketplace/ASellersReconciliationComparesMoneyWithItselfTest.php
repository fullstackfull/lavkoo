<?php

namespace Tests\Feature\Marketplace;

use App\Models\OrderItemCommission;
use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\SellerOrderBreakdownService;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * "Does what I sold add up to what I was credited?", asked in dinars, in riyals and after a refund (d:146).
 *
 * Three answers were wrong. A figure in dinars was cut to two decimals like every other of the seller's. The verdict allowed a cent of slack in every
 * currency, and a cent of a dinar is ten fils: a sale credited nine fils short was told that it reconciles. And the commission that a refund gave BACK was
 * taken off what the sale had earned, so every shop with one refund read that its money does not add up, by exactly the commission it had been returned:
 * 91.02 riyals credited against 83.64 recorded.
 *
 * What a sale was recorded as is read in the currency of its ORDER, as its delivery is. A commission recorded years ago may be labelled with the money its
 * customer was browsing in, and that label must not split a riyal account into two that cannot be compared.
 */
class ASellersReconciliationComparesMoneyWithItselfTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use SellsInSeveralCurrencies;

    private const TABLES_OF_THE_BOOKS = ['vendor_ledger_entries', 'order_item_commissions', 'order_transactions'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        foreach (self::TABLES_OF_THE_BOOKS as $table) {
            Schema::dropIfExists($table);
        }
        $this->createSellerLedgerTables();
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES_OF_THE_BOOKS as $table) {
            Schema::dropIfExists($table);
        }
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    public function test_sales_in_dinars_add_up_to_the_fils(): void
    {
        $this->sell(orderId: 1, currency: 'KWD', sale: 12.22, commission: 0.917);
        $this->sell(orderId: 2, currency: 'KWD', sale: 7.005, commission: 0.525);

        $answer = $this->reconciliation();

        $this->assertEquals(['lines' => 2, 'orders' => 2, 'gross' => 19.225], $answer['delivered']);
        $this->assertEquals(
            ['lines' => 2, 'commission' => 1.442, 'net' => 17.783, 'source' => SellerOrderBreakdownService::SOURCE_COMMISSION_LEDGER],
            $answer['recorded'],
        );
        $this->assertEquals(['entries' => 2, 'amount' => 17.783], $answer['credited']);
        $this->assertTrue($answer['reconciles']);
    }

    /** Nine fils: less than the cent that was the slack in every currency, and money a seller was not paid. */
    public function test_a_credit_that_is_nine_fils_short_does_not_reconcile(): void
    {
        $this->sell(orderId: 1, currency: 'KWD', sale: 12.22, commission: 0.917, credited: 12.211);

        $answer = $this->reconciliation();

        $this->assertEquals(11.303, $answer['recorded']['net']);
        $this->assertEquals(11.294, $answer['credited']['amount']);
        $this->assertFalse($answer['reconciles']);
    }

    /** The two decimals and the cent of slack of a riyal account are what they were: its books hold a fourth decimal that no payment does. */
    public function test_sales_in_riyals_are_compared_to_the_cent_as_they_were(): void
    {
        $this->sell(orderId: 1, currency: 'SAR', sale: 100.55, commission: 7.5413, charged: 7.54);
        $this->sell(orderId: 2, currency: null, sale: 98.4, commission: 7.38);

        $answer = $this->reconciliation();

        $this->assertEquals(['lines' => 2, 'orders' => 2, 'gross' => 198.95], $answer['delivered']);
        $this->assertEquals([14.92, 184.03, 184.03], [$answer['recorded']['commission'], $answer['recorded']['net'], $answer['credited']['amount']]);
        $this->assertTrue($answer['reconciles']);
        $this->assertSame(
            ['from', 'to', 'delivered', 'recorded', 'credited', 'gaps', 'reconciles'],
            array_keys($answer),
            'an account in one currency is answered the keys it always was',
        );
    }

    public function test_a_refund_takes_nothing_from_what_the_sale_was_recorded_as(): void
    {
        $this->sell(orderId: 1, currency: 'SAR', sale: 98.4, commission: 7.38);
        OrderItemCommission::where('order_id', 1)->update(['reversed_amount' => 7.38]);

        $answer = $this->reconciliation();

        $this->assertEquals(91.02, $answer['recorded']['net'], 'the 7.38 went back to the seller and is not taken from them here');
        $this->assertTrue($answer['reconciles']);
    }

    public function test_a_sale_nobody_credited_is_the_gap_and_its_amount_is_whole_after_a_refund(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 12.22, currency: 'KWD', on: now());
        $this->recordTheCommission(orderId: 1, currency: 'KWD', sale: 12.22, commission: 0.917);
        OrderItemCommission::where('order_id', 1)->update(['reversed_amount' => 0.917]);

        $answer = $this->reconciliation();

        $this->assertEquals(['count' => 1, 'amount' => 11.303], array_diff_key($answer['gaps']['earnings_without_credit'], ['sample' => null]));
        $this->assertEquals(11.303, $answer['gaps']['earnings_without_credit']['sample'][0]['amount']);
        $this->assertFalse($answer['reconciles']);
    }

    public function test_a_delivery_with_nothing_recorded_is_shown_to_the_fils(): void
    {
        $this->sell(orderId: 1, currency: 'KWD', sale: 12.22, commission: 0.917);
        $this->aDeliveredSale(orderId: 2, amount: 7.005, currency: 'KWD', on: now());

        $gap = $this->reconciliation()['gaps']['lines_without_earning'];

        $this->assertEquals([1, 7.005, 7.005], [$gap['count'], $gap['amount'], $gap['sample'][0]['price']]);
    }

    /** The label is the money a customer was browsing in, from before that was corrected. The order is what says the sale was in riyals. */
    public function test_a_commission_recorded_under_another_currency_does_not_withhold_the_figures(): void
    {
        $this->sell(orderId: 1, currency: 'SAR', sale: 98.4, commission: 7.38);
        OrderItemCommission::where('order_id', 1)->update(['currency' => 'USD']);

        $answer = $this->reconciliation();

        $this->assertArrayNotHasKey('totals_refused_because', $answer);
        $this->assertEquals([91.02, 91.02], [$answer['recorded']['net'], $answer['credited']['amount']]);
        $this->assertTrue($answer['reconciles']);
    }

    public function test_sales_in_two_currencies_are_given_side_by_side_on_every_side(): void
    {
        $this->sell(orderId: 1, currency: 'SAR', sale: 98.4, commission: 7.38);
        $this->sell(orderId: 2, currency: 'KWD', sale: 12.22, commission: 0.917);

        $answer = $this->reconciliation();

        $this->assertNull($answer['reconciles']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $answer['totals_refused_because']);
        $this->assertSame([null, null, null, null], [$answer['delivered']['gross'], $answer['recorded']['commission'], $answer['recorded']['net'], $answer['credited']['amount']]);
        $this->assertSame([2, 2, 2], [$answer['delivered']['lines'], $answer['recorded']['lines'], $answer['credited']['entries']], 'what is counted is still counted');
        $this->assertEquals([
            ['currency_code' => 'KWD', 'lines' => 1, 'orders' => 1, 'gross' => 12.22],
            ['currency_code' => 'SAR', 'lines' => 1, 'orders' => 1, 'gross' => 98.4],
        ], $answer['delivered_by_currency']);
        $this->assertEquals([
            ['currency_code' => 'KWD', 'lines' => 1, 'commission' => 0.917, 'net' => 11.303],
            ['currency_code' => 'SAR', 'lines' => 1, 'commission' => 7.38, 'net' => 91.02],
        ], $answer['recorded_by_currency']);
        $this->assertEquals([
            ['currency_code' => 'KWD', 'entries' => 1, 'amount' => 11.303],
            ['currency_code' => 'SAR', 'entries' => 1, 'amount' => 91.02],
        ], $answer['credited_by_currency']);
    }

    /** A shop whose commissions were never recorded per line is read from its payments, to the same decimals. */
    public function test_a_shop_with_no_commission_per_line_is_read_from_its_payments(): void
    {
        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('seller_is');
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->timestamps();
        });
        $this->aDeliveredSale(orderId: 1, amount: 12.22, currency: 'KWD', on: now());
        DB::table('order_transactions')->insert([
            'order_id' => 1, 'seller_id' => self::SELLER, 'seller_is' => 'seller', 'admin_commission' => 0.917, 'seller_amount' => 11.303,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertEquals(
            ['lines' => 1, 'commission' => 0.917, 'net' => 11.303, 'source' => SellerOrderBreakdownService::SOURCE_ORDER_TRANSACTION],
            $this->reconciliation()['recorded'],
        );
    }

    /** A delivered sale, the commission recorded for its line and the two entries the ledger wrote of it, which may be made to differ from the record. */
    private function sell(int $orderId, ?string $currency, float $sale, float $commission, ?float $credited = null, ?float $charged = null): void
    {
        $this->aDeliveredSale(orderId: $orderId, amount: $sale, currency: $currency, on: Carbon::now());
        $lineId = $this->recordTheCommission(orderId: $orderId, currency: $currency, sale: $sale, commission: $commission);

        foreach ([
            [VendorLedgerEntry::TYPE_ORDER_EARNING, $credited ?? $sale, 0.0],
            [VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 0.0, $charged ?? $commission],
        ] as [$type, $credit, $debit]) {
            app(VendorLedger::class)->record(
                sellerId: self::SELLER,
                entryType: $type,
                credit: $credit,
                debit: $debit,
                referenceType: 'order_details',
                referenceId: $lineId,
                currency: $currency,
            );
        }
    }

    private function recordTheCommission(int $orderId, ?string $currency, float $sale, float $commission): int
    {
        $lineId = (int) DB::table('order_details')->where('order_id', $orderId)->value('id');

        OrderItemCommission::create([
            'order_id' => $orderId, 'order_details_id' => $lineId, 'seller_id' => self::SELLER, 'seller_is' => 'seller',
            'commissionable_amount' => $sale, 'commission_amount' => $commission, 'seller_net_amount' => round($sale - $commission, 4), 'currency' => $currency,
        ]);

        return $lineId;
    }

    /** @return array<string, mixed> */
    private function reconciliation(): array
    {
        return $this->sellerApi('get', 'seller-center/finance/reconciliation')->assertOk()->json();
    }
}
