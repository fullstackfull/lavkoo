<?php

namespace Tests\Feature\Money;

use App\Services\Orders\Reconciliation\NotJudged;
use App\Services\Orders\Reconciliation\OrderDifference;
use App\Services\Orders\Reconciliation\OrderMoneyReader;
use App\Services\Payments\ChecksOfTheMoney;
use App\Services\Payments\DifferencesOfACheck;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsTheOrderMoneyWorld;
use Tests\Support\CapturesTableState;
use Tests\TestCase;

/**
 * The read-only proof that the money of the orders is one story (m:882): a clean world of six markets has nothing to explain, one planted difference of
 * each kind is found under its own name, two currencies are never added, and nothing is written.
 */
class OrdersReconcileCommandTest extends TestCase
{
    use BuildsTheOrderMoneyWorld;
    use CapturesTableState;

    private const CARD_DELIVERED_AND_REFUNDED = 401;

    private const CASH_DELIVERED = 402;

    private const CARD_ON_ITS_WAY = 403;

    private const CASH_ON_ITS_WAY = 404;

    private const PAID_FROM_THE_WALLET = 405;

    private string $evidence = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheOrderMoneyWorld();
        $this->sixMarketsWithNothingWrong();
    }

    protected function tearDown(): void
    {
        if ($this->evidence !== '') {
            unlink($this->evidence);
        }

        parent::tearDown();
    }

    public function test_six_markets_with_nothing_wrong_have_nothing_unexplained(): void
    {
        [$exitCode, $report] = $this->reconcile();

        $this->assertSame(0, $exitCode, json_encode($this->unexplained($report)));
        $this->assertSame([], $this->unexplained($report));
        $this->assertSame(0, $this->check($report, 'class C: rounding the platform itself produces')['facts']['rows']);
        $this->assertSame(0, $report['read_only_proof']['write_statements']);
    }

    public function test_every_kind_of_difference_is_found_named_and_counted_and_no_other_is(): void
    {
        foreach (OrderDifference::cases() as $kind) {
            DB::beginTransaction();
            $id = $this->plant($kind);
            [$exitCode, $report] = $this->reconcile(['--list-unexplained' => 5]);
            DB::rollBack();

            $this->assertSame([$kind->value => 1], $this->unexplained($report), "one difference was planted: {$kind->name}");
            $this->assertSame(1, $exitCode, $kind->name);
            $facts = $this->check($report, 'class E: ' . explode(': ', $kind->value, 2)[1])['facts'];
            // Lines and settlements do not say their market: it went with the order.
            $market = in_array($kind, [OrderDifference::LinesWithoutOrder, OrderDifference::SettlementWithoutOrder], true) ? 'no market' : 'KW';
            $this->assertSame(["{$market} KWD"], array_keys($facts['by_market']), $kind->name);
            $this->assertSame([(string) $id], $facts['listed_ids'], $kind->name);
        }
    }

    /** The money of a cash order came in with the goods and no gateway holds it, so a refund of it is a refund of the order itself. */
    public function test_a_refund_of_an_order_no_gateway_took_is_held_against_the_order(): void
    {
        foreach ([self::CASH_DELIVERED, self::PAID_FROM_THE_WALLET] as $orderId) {
            $this->aRefundThatNamesWhatWasPaid(orderId: $orderId, amount: self::costOf('KW'), currency: 'KWD');
        }

        $this->assertSame([], $this->unexplained($this->reconcile()[1]));
    }

    public function test_a_refund_of_an_order_no_gateway_took_in_another_money_or_of_more_than_it_cost_is_found(): void
    {
        foreach (['another money' => [self::costOf('KW'), 'SAR'], 'more than it cost' => [self::costOf('KW') + 0.003, 'KWD']] as $what => [$amount, $currency]) {
            DB::beginTransaction();
            $this->aRefundThatNamesWhatWasPaid(orderId: self::CASH_DELIVERED, amount: $amount, currency: $currency);
            $found = $this->unexplained($this->reconcile()[1]);
            DB::rollBack();

            $this->assertSame([OrderDifference::RefundOtherWay->value => 1], $found, $what);
        }
    }

    private function aRefundThatNamesWhatWasPaid(int $orderId, float $amount, string $currency): void
    {
        DB::table('refund_transactions')->insert([
            'order_id' => $orderId, 'payment_method' => 'cash', 'currency_code' => 'KWD', 'storefront_country' => 'KW', 'amount' => self::costOf('KW'),
            'original_payment_amount' => $amount, 'original_payment_currency' => $currency,
        ]);
    }

    /** One line lost of two is a total that does not add up, and so is every line lost. An order that costs nothing has nothing to add up. */
    public function test_an_order_that_costs_something_and_has_no_line_left_is_a_difference(): void
    {
        DB::table('orders')->insert(['id' => 499, 'customer_id' => 7, 'order_amount' => 0, 'payment_method' => 'cash_on_delivery', 'storefront_country' => 'KW', 'currency_code' => 'KWD']);
        [$exitCode, $report] = $this->reconcile();
        $this->assertSame(0, $exitCode);
        $this->assertSame(['warn', 1], [$this->check($report, 'class B: ' . NotJudged::NoLines->value)['status'], $this->check($report, 'class B: ' . NotJudged::NoLines->value)['facts']['rows']]);

        DB::table('order_details')->where('order_id', self::CASH_DELIVERED)->delete();
        [$exitCode, $report] = $this->reconcile(['--list-unexplained' => 5]);

        $this->assertSame(1, $exitCode);
        $this->assertSame([OrderDifference::Lines->value => 1], $this->unexplained($report));
        $facts = $this->check($report, 'class E: the total is not its lines, tax, shipping and discounts')['facts'];
        $this->assertSame([['KW KWD' => ['rows' => 1, 'amount' => '5.475 KWD']], [(string) self::CASH_DELIVERED]], [$facts['by_market'], $facts['listed_ids']]);
    }

    /** What an order leaves behind is reported under the order it names, once for all its rows, in each currency by itself. */
    public function test_an_order_that_is_gone_is_found_by_its_settlement_and_by_its_lines(): void
    {
        DB::table('orders')->where('id', self::CASH_DELIVERED)->delete();

        [$exitCode, $report] = $this->reconcile(['--list-unexplained' => 5]);

        $this->assertSame(1, $exitCode);
        $settled = $this->check($report, 'class E: a transaction row of an order that is not there')['facts'];
        $lines = $this->check($report, 'class E: lines of an order that is not there')['facts'];
        // The whole order came with the cash: 5.475. Its two lines are 3 x 1.125 less the discount of 0.05.
        $this->assertSame(['no market KWD' => ['rows' => 1, 'amount' => '5.475 KWD']], $settled['by_market']);
        $this->assertSame(['no market KWD' => ['rows' => 1, 'amount' => '3.325 KWD']], $lines['by_market']);
        $this->assertSame([[(string) self::CASH_DELIVERED], [(string) self::CASH_DELIVERED]], [$settled['listed_ids'], $lines['listed_ids']]);

        DB::table('order_details')->where('order_id', self::CASH_DELIVERED)->where('qty', 1)->update(['currency_code' => 'SAR']);
        [$exitCode, $report] = $this->reconcile(['--explained' => $this->evidenceNaming(self::CASH_DELIVERED . ' # removed on request, see the note')]);
        $this->assertSame(0, $exitCode);
        $this->assertSame(['no market KWD', 'no market SAR'], array_keys($this->check($report, 'class D: differences explained with evidence')['facts']['by_market']));
    }

    public function test_a_line_that_names_no_order_is_a_line_without_one(): void
    {
        Schema::table('order_details', static fn (Blueprint $table) => $table->unsignedBigInteger('order_id')->nullable()->change());
        DB::table('order_details')->insert([
            ['order_id' => null, 'price' => 1.125, 'qty' => 2, 'discount' => 0.05, 'currency_code' => 'KWD'],
            ['order_id' => null, 'price' => 1, 'qty' => 1, 'discount' => 0, 'currency_code' => 'KWD'],
        ]);

        [$exitCode, $report] = $this->reconcile(['--list-unexplained' => 5]);

        $this->assertSame(1, $exitCode);
        $lines = $this->check($report, 'class E: lines of an order that is not there')['facts'];
        $this->assertSame(['no market KWD' => ['rows' => 1, 'amount' => '3.200 KWD']], $lines['by_market']);
        $this->assertSame(['0'], $lines['listed_ids']);
    }

    /** More orders gone than one page holds: the last one is found too, and an order that is there is not taken for one. */
    public function test_every_settlement_without_an_order_is_found_in_a_store_that_lost_more_than_a_page_of_them(): void
    {
        $gone = range(5001, 5001 + OrderMoneyReader::PAGE);
        DB::table('order_transactions')->insert(array_map(static fn (int $id): array => [
            'order_id' => $id, 'seller_id' => 1, 'received_by' => 'admin', 'status' => 'disburse', 'currency_code' => 'KWD', 'order_amount' => 1,
        ], $gone));

        [, $report] = $this->reconcile();

        $this->assertSame([OrderDifference::SettlementWithoutOrder->value => count($gone)], $this->unexplained($report));
    }

    public function test_the_totals_of_two_currencies_are_never_one_number(): void
    {
        [, $report] = $this->reconcile();

        $read = $this->check($report, 'orders read');
        $due = $this->check($report, 'still due from customers')['facts']['by_market'];

        $this->assertSame(['AE AED', 'BH BHD', 'KW KWD', 'OM OMR', 'QA QAR', 'SA SAR'], array_keys($read['facts']['by_market']));
        // 3 x 1.345 - 0.05 + 0.15 + 2 = 6.135 rials an order, and five orders of it.
        $this->assertSame(['rows' => 5, 'amount' => '30.675 OMR'], $read['facts']['by_market']['OM OMR']);
        $this->assertSame(['rows' => 1, 'amount' => '6.135 OMR'], $due['OM OMR']);
        $this->assertSame(['rows' => 1, 'amount' => '32.85 SAR'], $due['SA SAR']);
        $this->assertArrayNotHasKey('amount', $read['facts'], 'there is no figure for all the markets together');
    }

    public function test_it_writes_nothing(): void
    {
        $this->plant(OrderDifference::Lines);
        $before = $this->rowsOfTheMoney();

        $this->reconcile(['--list-unexplained' => 5]);

        $this->assertEquals($before, $this->rowsOfTheMoney());
    }

    /** One cent of a riyal and five thousandths of a dinar are both money: neither is forgiven, and the smallest unit is each currency's own. */
    public function test_a_difference_is_judged_in_the_smallest_unit_of_its_own_currency(): void
    {
        DB::table('payment_requests')->where('transaction_id', 'ref-103')->increment('payment_amount', 0.01);
        DB::table('payment_requests')->where('transaction_id', 'ref-603')->increment('payment_amount', 0.001);

        [, $report] = $this->reconcile();

        $facts = $this->check($report, 'class E: the captured amount is not what its orders cost')['facts'];
        $this->assertSame(['OM OMR' => ['rows' => 1, 'amount' => '0.001 OMR'], 'SA SAR' => ['rows' => 1, 'amount' => '0.01 SAR']], $facts['by_market']);
    }

    /** An order of 5.475 dinars whose payment was asked for as a screen shows it: 5.47, cut to the two decimals this shop shows money with. */
    public function test_rounding_the_platform_produces_is_a_class_of_its_own_and_is_not_called_explained(): void
    {
        DB::table('payment_requests')->where('transaction_id', 'ref-403')->update(['payment_amount' => 5.47]);

        [$exitCode, $report] = $this->reconcile();

        $rounding = $this->check($report, 'class C: rounding the platform itself produces');
        $this->assertSame(0, $exitCode);
        $this->assertSame('warn', $rounding['status']);
        $this->assertSame(['KW KWD' => ['rows' => 1, 'amount' => '0.005 KWD']], $rounding['facts']['by_market']);
        $this->assertSame(0, $this->check($report, 'class D: differences explained with evidence')['facts']['rows']);
    }

    /** Two lines settled to the fils one by one may be out by one fils when they are added; two fils is more than their halves can make. */
    public function test_what_settling_each_line_by_itself_can_leave_is_rounding_and_one_coin_more_is_not(): void
    {
        DB::table('orders')->where('id', 404)->increment('order_amount', 0.001);
        [$exitCode, $report] = $this->reconcile();
        $this->assertSame([0, ['KW KWD' => ['rows' => 1, 'amount' => '0.001 KWD']]], [$exitCode, $this->check($report, 'class C: rounding the platform itself produces')['facts']['by_market']]);

        DB::table('orders')->where('id', 404)->increment('order_amount', 0.001);
        [$exitCode, $report] = $this->reconcile();
        $this->assertSame([1, 0], [$exitCode, $this->check($report, 'class C: rounding the platform itself produces')['facts']['rows']]);
    }

    public function test_an_old_order_without_a_currency_is_read_in_the_base_currency_and_counted(): void
    {
        DB::table('orders')->where('id', 103)->update(['currency_code' => null, 'storefront_country' => null]);
        DB::table('payment_requests')->where('transaction_id', 'ref-103')->update(['storefront_country' => null]);

        [$exitCode, $report] = $this->reconcile();

        $this->assertSame(0, $exitCode);
        $this->assertSame(['no market SAR' => ['rows' => 1, 'amount' => '32.85 SAR']], $this->check($report, 'class A: orders that name no currency, read in the base currency')['facts']['by_market']);
    }

    public function test_an_old_order_charged_in_a_currency_whose_rate_was_not_kept_is_not_judged_and_is_not_passed_in_silence(): void
    {
        DB::table('orders')->where('id', 103)->update(['currency_code' => null]);
        DB::table('payment_requests')->where('transaction_id', 'ref-103')->update(['currency_code' => 'USD', 'payment_amount' => 8.76]);

        [$exitCode, $report] = $this->reconcile();

        $this->assertSame(0, $exitCode);
        $this->assertSame('warn', $this->check($report, 'class B: ' . NotJudged::ChargedInAnotherCurrency->value)['status']);
        $this->assertSame(1, $this->check($report, 'class B: ' . NotJudged::ChargedInAnotherCurrency->value)['facts']['rows']);
    }

    public function test_a_wallet_refund_from_before_credits_named_their_refund_is_found_by_its_amount_and_said_to_be_so(): void
    {
        DB::table('wallet_transactions')->where('credit', self::MARKETS['KW'][1])->update(['reference' => 'order_refund']);

        [$exitCode, $report] = $this->reconcile();

        $this->assertSame(0, $exitCode);
        $this->assertSame(1, $this->check($report, 'class B: ' . NotJudged::UnnamedWalletRefund->value)['facts']['rows']);
    }

    /** The rows that another report judges are counted here and not judged, so the sum of what was read is the sum of what was sold. */
    public function test_what_another_report_judges_is_counted_and_named(): void
    {
        [, $report] = $this->reconcile();

        $this->assertSame(6, $this->check($report, 'class B: ' . NotJudged::Wallet->value)['facts']['rows']);
        $this->assertSame(6, $this->check($report, 'class B: ' . NotJudged::CashOnDelivery->value)['facts']['rows']);
        $this->assertSame(1, $this->check($report, 'class B: ' . NotJudged::Till->value)['facts']['rows']);
        $this->assertSame(1, $this->check($report, 'class B: ' . NotJudged::WalletTopUp->value)['facts']['rows']);
    }

    public function test_a_difference_named_in_the_evidence_file_is_explained_and_no_other_is(): void
    {
        $this->plant(OrderDifference::PaymentAmount);

        [$exitCode, $report] = $this->reconcile(['--explained' => $this->evidenceNaming(self::CARD_ON_ITS_WAY . ' # seen with the gateway')]);
        $this->assertSame(0, $exitCode);
        $this->assertSame(1, $this->check($report, 'class D: differences explained with evidence')['facts']['rows']);

        $this->plant(OrderDifference::SettlementMissing);
        [$exitCode, $report] = $this->reconcile(['--explained' => $this->evidence]);
        $this->assertSame(1, $exitCode);
        $this->assertSame([OrderDifference::SettlementMissing->value => 1], $this->unexplained($report));
    }

    /** The nightly run warns once of a difference; the page keeps it for as long as it is there. */
    public function test_a_run_that_looks_for_new_differences_warns_of_each_of_them_once(): void
    {
        Storage::fake('local');
        $look = fn (): int => Artisan::call(ChecksOfTheMoney::ORDERS);
        $open = static fn (): int => DifferencesOfACheck::lastFoundBy(check: ChecksOfTheMoney::ORDERS)['count'];

        $this->assertSame([0, 0], [$look(), $open()]);
        $this->plant(OrderDifference::SettlementMissing);
        $this->assertSame([1, 1], [$look(), $open()], 'new since the last run');
        $this->assertSame([0, 1], [$look(), $open()], 'known, and still open');
        $this->assertStringContainsString('Differences: 1, new since the last run: 0.', Artisan::output());
        $this->plant(OrderDifference::RefundWithoutOrder);
        $this->assertSame([1, 2], [$look(), $open()], 'a new one beside an old one');
        $this->assertSame(1, $this->reconcile()[0], 'without the option every open difference still fails');

        $this->artisan('orders:reconcile', ['--only-new' => true, '--expect-database' => 'another_one'])->assertExitCode(1);
        $this->assertSame(2, $open(), 'a run that was refused forgets nothing');
    }

    public function test_an_evidence_file_with_a_line_that_is_not_an_id_is_refused_whole(): void
    {
        $this->artisan('orders:reconcile', ['--explained' => $this->evidenceNaming('401 and the one after it')])
            ->expectsOutputToContain('Line 1 of the evidence file is not the id of an order or of a payment')
            ->assertExitCode(1);
    }

    public function test_it_refuses_a_database_that_is_not_the_one_it_was_told_to_expect(): void
    {
        [$exitCode, $report] = $this->reconcile(['--expect-database' => 'another_copy']);

        $this->assertSame(1, $exitCode);
        $this->assertSame('refused', $report['verdict']);
    }

    /** A page is a page of the reading and not of the report: the row after the last full page is read too. */
    public function test_the_last_order_of_a_store_larger_than_a_page_is_read(): void
    {
        $last = 1000 + OrderMoneyReader::PAGE;
        $orders = array_map(static fn (int $id): array => ['id' => $id, 'order_amount' => 5, 'payment_method' => 'cash_on_delivery', 'storefront_country' => 'KW', 'currency_code' => 'KWD'], range(1001, $last));
        $lines = array_map(static fn (int $id): array => ['order_id' => $id, 'price' => $id === $last ? 4 : 5, 'qty' => 1], range(1001, $last));
        DB::table('orders')->insert($orders);
        DB::table('order_details')->insert($lines);

        [, $report] = $this->reconcile(['--list-unexplained' => 5]);

        $this->assertSame([OrderDifference::Lines->value => 1], $this->unexplained($report));
        $this->assertSame([(string) $last], $this->check($report, 'class E: the total is not its lines, tax, shipping and discounts')['facts']['listed_ids']);
    }

    /** One difference of one kind in the Kuwaiti books, five thousandths of a dinar where the kind is an amount, and the id it is reported under. */
    private function plant(OrderDifference $kind): int|string
    {
        $orders = static fn (int $id, array $set) => DB::table('orders')->where('id', $id)->update($set);
        $payment = static fn (array $set) => DB::table('payment_requests')->where('transaction_id', 'ref-' . self::CARD_ON_ITS_WAY)->update($set);
        $settled = static fn (array $set) => DB::table('order_transactions')->where('order_id', self::CASH_DELIVERED)->update($set);
        $refund = static fn (array $set) => DB::table('refund_transactions')->where('order_id', self::CARD_DELIVERED_AND_REFUNDED)->update($set);
        $anotherRefund = static fn (array $facts) => DB::table('refund_transactions')->insert($facts + ['payment_method' => 'manual', 'currency_code' => 'KWD', 'storefront_country' => 'KW']);

        switch ($kind) {
            case OrderDifference::Lines:
                DB::table('order_details')->where('order_id', self::CASH_DELIVERED)->where('qty', 1)->update(['discount' => 0.005]);

                return self::CASH_DELIVERED;
            case OrderDifference::LinesWithoutOrder:
                DB::table('order_details')->insert(['order_id' => 999999, 'price' => 1, 'qty' => 1, 'discount' => 0, 'currency_code' => 'KWD']);

                return 999999;
            case OrderDifference::Due:
                $this->anEditOf(orderId: self::PAID_FROM_THE_WALLET, facts: ['order_due_amount' => 0.005, 'order_due_payment_status' => 'unpaid']);

                return self::PAID_FROM_THE_WALLET;
            case OrderDifference::ToGiveBack:
                $this->anEditOf(orderId: self::PAID_FROM_THE_WALLET, facts: ['order_return_amount' => 0.005, 'order_return_payment_status' => 'pending']);

                return self::PAID_FROM_THE_WALLET;
            case OrderDifference::PaymentMissing:
                $payment(['is_paid' => 0]);

                return self::CARD_ON_ITS_WAY;
            case OrderDifference::PaymentAmount:
                $payment(['payment_amount' => self::costOf('KW') + 0.003]);

                return self::CARD_ON_ITS_WAY;
            case OrderDifference::PaymentCurrency:
                $payment(['currency_code' => 'SAR']);

                return self::CARD_ON_ITS_WAY;
            case OrderDifference::PaymentMarket:
                $payment(['storefront_country' => 'SA']);

                return self::CARD_ON_ITS_WAY;
            case OrderDifference::CapturedNotPaid:
                $orders(self::CARD_ON_ITS_WAY, ['payment_status' => 'unpaid']);

                return self::CARD_ON_ITS_WAY;
            case OrderDifference::PaymentWithoutOrder:
                return $this->aPayment(market: 'KW', amount: 3, reference: 'ref-nobody');
            case OrderDifference::SettlementMissing:
                DB::table('order_transactions')->where('order_id', self::CASH_DELIVERED)->delete();

                return self::CASH_DELIVERED;
            case OrderDifference::SettledTwice:
                $this->delivered(self::CASH_DELIVERED);

                return self::CASH_DELIVERED;
            case OrderDifference::SettlementOpen:
                $settled(['status' => 'hold']);

                return self::CASH_DELIVERED;
            case OrderDifference::SettledAmount:
                $settled(['order_amount' => self::costOf('KW') + 0.003]);

                return self::CASH_DELIVERED;
            case OrderDifference::SettledWithTheCoupon:
                $this->aCardSale(id: 407, market: 'KW', coupon: 0.5);
                $this->delivered(407);
                DB::table('order_transactions')->where('order_id', 407)->increment('order_amount', 0.5);

                return 407;
            case OrderDifference::SettledCommission:
                $settled(['admin_commission' => 0.303]);

                return self::CASH_DELIVERED;
            case OrderDifference::SettledTax:
                $settled(['tax' => 0.153]);

                return self::CASH_DELIVERED;
            case OrderDifference::SettledCurrency:
                $settled(['currency_code' => 'SAR']);

                return self::CASH_DELIVERED;
            case OrderDifference::SettlementWithoutOrder:
                DB::table('order_transactions')->insert(['order_id' => 999999, 'seller_id' => 1, 'received_by' => 'admin', 'status' => 'disburse', 'order_amount' => 1, 'currency_code' => 'KWD']);

                return 999999;
            case OrderDifference::RefundWithoutOrder:
                $anotherRefund(['order_id' => 999999, 'amount' => 1]);

                return 999999;
            case OrderDifference::RefundOfUnpaidOrder:
                $anotherRefund(['order_id' => self::CASH_ON_ITS_WAY, 'amount' => 1]);

                return self::CASH_ON_ITS_WAY;
            case OrderDifference::RefundCurrency:
                $refund(['currency_code' => 'SAR']);

                return self::CARD_DELIVERED_AND_REFUNDED;
            case OrderDifference::RefundAmount:
                DB::table('refund_requests')->where('order_id', self::CARD_DELIVERED_AND_REFUNDED)->update(['amount' => self::MARKETS['KW'][1] + 0.003]);

                return self::CARD_DELIVERED_AND_REFUNDED;
            case OrderDifference::RefundUnrecorded:
                DB::table('refund_transactions')->where('order_id', self::CARD_DELIVERED_AND_REFUNDED)->delete();

                return self::CARD_DELIVERED_AND_REFUNDED;
            case OrderDifference::RefundOverOrder:
                $anotherRefund(['order_id' => self::CARD_DELIVERED_AND_REFUNDED, 'amount' => self::costOf('KW')]);

                return self::CARD_DELIVERED_AND_REFUNDED;
            case OrderDifference::RefundOtherWay:
                $refund(['original_payment_amount' => 4, 'original_payment_currency' => 'SAR']);

                return self::CARD_DELIVERED_AND_REFUNDED;
            case OrderDifference::RefundNotInWallet:
                DB::table('wallet_transactions')->where('credit', self::MARKETS['KW'][1])->delete();

                return self::CARD_DELIVERED_AND_REFUNDED;
        }
    }

    /**
     * @param array<string, mixed> $options
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function reconcile(array $options = []): array
    {
        $exitCode = Artisan::call('orders:reconcile', $options + ['--json' => true]);

        return [$exitCode, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)];
    }

    /** @return array<string, int> kind => how many, of every kind that has any */
    private function unexplained(array $report): array
    {
        $found = [];

        foreach (OrderDifference::cases() as $kind) {
            $rows = $this->check($report, 'class E: ' . explode(': ', $kind->value, 2)[1])['facts']['rows'];
            $found += $rows > 0 ? [$kind->value => $rows] : [];
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private function check(array $report, string $name): array
    {
        $named = array_values(array_filter($report['checks'], static fn (array $check): bool => $check['name'] === $name));
        $this->assertCount(1, $named, "the report has one check named {$name}");

        return $named[0];
    }

    private function evidenceNaming(string $lines): string
    {
        $this->evidence = tempnam(sys_get_temp_dir(), 'evidence');
        file_put_contents($this->evidence, $lines . "\n");

        return $this->evidence;
    }

    /** @return array<string, mixed> */
    private function rowsOfTheMoney(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->get()->all(), array_combine(self::TABLES_OF_THE_MONEY, self::TABLES_OF_THE_MONEY));
    }
}
