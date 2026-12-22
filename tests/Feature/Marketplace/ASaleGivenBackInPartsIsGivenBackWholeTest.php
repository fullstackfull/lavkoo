<?php

namespace Tests\Feature\Marketplace;

use App\Models\OrderItemCommission;
use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\RefundReversalService;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * A line refunded in parts takes back what it earned and gives back what it was charged, to the last fils (d:146).
 *
 * The ledger works out each refund as a share of the line and reads what is left of it back from the commission it has already returned. In riyals that share
 * has a fourth decimal to stand on. In dinars it does not: a third of a commission of 3.704 is 1.23466, the ledger was given a quarter of a fils nobody can
 * pay, and once the thirds are whole coins, three of them no longer make one line. So the parts are counted in the money itself, and the refund that takes
 * the last of the earning gives back the last of the commission.
 *
 * The riyal figures here are the base commit's.
 */
class ASaleGivenBackInPartsIsGivenBackWholeTest extends TestCase
{
    use BuildsWalletAndVendorLedgerSchema;
    use WritesSellerLedger;

    private const LINE = 900;

    private const ANOTHER_LINE = 901;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildRefundReversalTables();
        $this->useDefaultCurrency(code: 'SAR');
        Schema::create('refund_requests', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_details_id');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('refund_requests');

        parent::tearDown();
    }

    public function test_three_thirds_of_a_line_in_dinars_leave_nothing_behind(): void
    {
        $this->sell(line: self::LINE, currency: 'KWD', sale: 37.035, commission: 3.704);

        $this->assertSame([[12.345, 1.235], [12.345, 1.235], [12.345, 1.234]], $this->giveBack(self::LINE, 12.345, 12.345, 12.345));

        $this->assertSame(0.0, $this->balance('KWD'));
        $this->assertSame(3.704, (float) $this->snapshot(self::LINE)->reversed_amount, 'the whole commission is given back and no more');
    }

    /**
     * The lines of an order are settled together, so one of them can earn a fils that the line beside it did not: 1.0004 and 1.0004 are 1.000 and 1.001. The
     * refund of the second is of 1.0004, and gives the line back.
     */
    public function test_a_whole_line_given_back_leaves_no_part_of_a_coin_behind(): void
    {
        $this->sell(line: self::LINE, currency: 'KWD', sale: 1.001, commission: 0.101);

        $this->assertSame([[1.001, 0.101]], $this->giveBack(self::LINE, 1.0004));
        $this->assertSame(0.0, $this->balance('KWD'));
    }

    /** A fils is money: a refund that leaves one leaves it to the seller. */
    public function test_a_refund_that_leaves_one_coin_leaves_it(): void
    {
        $this->sell(line: self::LINE, currency: 'KWD', sale: 1.001, commission: 0.101);

        $this->assertSame([[1.0, 0.101], [0.001, 0.0]], $this->giveBack(self::LINE, 1.0, 0.001));
    }

    /** Two refunds of one line and one of the line beside it: neither counts the money of the other. */
    public function test_what_another_line_gave_back_is_not_counted_on_this_one(): void
    {
        $this->sell(line: self::LINE, currency: 'KWD', sale: 24.69, commission: 2.469);
        $this->sell(line: self::ANOTHER_LINE, currency: 'KWD', sale: 24.69, commission: 2.469);

        $this->giveBack(self::ANOTHER_LINE, 12.345);

        $this->assertSame([[12.345, 1.235], [12.345, 1.234]], $this->giveBack(self::LINE, 12.345, 12.345));
        $this->assertSame(11.111, $this->balance('KWD'), 'what is left is the other half of the other line: 12.345 less 1.234');
    }

    public function test_a_refund_of_more_than_the_line_earned_takes_the_line_and_no_more(): void
    {
        $this->sell(line: self::LINE, currency: 'KWD', sale: 12.22, commission: 0.917);

        $this->assertSame([[12.22, 0.917]], $this->giveBack(self::LINE, 12.831), 'the customer is given the tax back as well, which the seller never earned');
        $this->assertNothingIsLeftToGiveBack(self::LINE);
        $this->assertSame(0.0, $this->balance('KWD'));
    }

    public function test_a_line_in_dinars_that_was_charged_no_commission_is_taken_back_all_the_same(): void
    {
        $this->sell(line: self::LINE, currency: 'KWD', sale: 12.22, commission: 0.0);

        $this->assertSame([[6.11, 0.0], [6.11, 0.0]], $this->giveBack(self::LINE, 6.11, 6.11));
        $this->assertNothingIsLeftToGiveBack(self::LINE);
    }

    public function test_the_same_refund_is_taken_once(): void
    {
        $this->sell(line: self::LINE, currency: 'KWD', sale: 37.035, commission: 3.704);
        $refund = $this->refundRequest(self::LINE);

        $this->reverse(line: self::LINE, amount: 37.035, refund: $refund);
        $this->reverse(line: self::LINE, amount: 37.035, refund: $refund);

        $this->assertSame(0.0, $this->balance('KWD'));
        $this->assertSame(2, VendorLedgerEntry::where('reference_type', 'refund_order_details')->count());
    }

    /** A store whose own money is the dinar, with rows from before a line recorded its currency. */
    public function test_a_line_that_names_no_currency_is_in_the_stores_own(): void
    {
        DB::table('currencies')->update(['code' => 'KWD']);
        $this->sell(line: self::LINE, currency: null, sale: 37.035, commission: 3.704);
        DB::table('vendor_ledger_entries')->update(['currency' => null]);

        $this->assertSame([[12.345, 1.235], [12.345, 1.235], [12.345, 1.234]], $this->giveBack(self::LINE, 12.345, 12.345, 12.345));
    }

    public function test_thirds_of_a_line_in_riyals_are_what_they_were(): void
    {
        $this->sell(line: self::LINE, currency: 'SAR', sale: 301.65, commission: 22.6238);

        $this->assertSame([[100.55, 7.5413], [100.55, 7.5413], [100.5491, 7.5412]], $this->giveBack(self::LINE, 100.55, 100.55, 100.55));

        $this->assertSame(0.0009, $this->balance('SAR'), 'less than a tenth of a halala stays on the line, as it always has');
    }

    /** A sale as the order writer leaves it: the earning, the commission charged on it and the record of both. */
    private function sell(int $line, ?string $currency, float $sale, float $commission): void
    {
        $this->earning(amount: $sale, currency: $currency, changes: ['referenceId' => $line]);
        $this->charge(amount: $commission, currency: $currency, changes: ['referenceId' => $line]);

        OrderItemCommission::create([
            'order_id' => 5, 'order_details_id' => $line, 'seller_id' => self::SELLER, 'seller_is' => 'seller', 'currency' => $currency,
            'commissionable_amount' => $sale, 'commission_amount' => $commission, 'seller_net_amount' => round($sale - $commission, 4), 'reversed_amount' => 0,
        ]);
    }

    /** @return list<array{float, float}> what each refund, a request of its own, took from the earning and gave back of the commission */
    private function giveBack(int $line, float ...$amounts): array
    {
        return array_map(function (float $amount) use ($line): array {
            $reversal = $this->reverse(line: $line, amount: $amount, refund: $this->refundRequest($line));

            return [$reversal['refund_debit'], $reversal['commission_credit']];
        }, $amounts);
    }

    /** @return array{refund_debit: float, commission_credit: float} */
    private function reverse(int $line, float $amount, int $refund): array
    {
        return app(RefundReversalService::class)->reverseForOrderLine(orderDetailsId: $line, refundedAmount: $amount, refundReference: $refund);
    }

    private function refundRequest(int $line): int
    {
        return DB::table('refund_requests')->insertGetId(['order_details_id' => $line, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function assertNothingIsLeftToGiveBack(int $line): void
    {
        $this->assertSame([[0.0, 0.0]], $this->giveBack($line, 0.001));
    }

    private function balance(string $currency): float
    {
        return round(app(VendorLedger::class)->balancesByCurrency(sellerId: self::SELLER)[$currency]['balance'], 4);
    }

    private function snapshot(int $line): OrderItemCommission
    {
        return OrderItemCommission::where('order_details_id', $line)->sole();
    }
}
