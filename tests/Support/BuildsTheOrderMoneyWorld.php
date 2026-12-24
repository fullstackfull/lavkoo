<?php

namespace Tests\Support;

use App\Services\RefundStatusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The rows the money of an order is spread over -- its lines, its captured payment, the row its delivery settled, its edits, its refunds and the wallet --
 * for one shop that sells in six markets, each in its own currency. The tables come from the shared schema and from the migrations that shipped them.
 *
 * It writes rows and works nothing out through the application, so a report that is right about this world is not right because it asked the code it judges.
 */
trait BuildsTheOrderMoneyWorld
{
    use BuildsFulfillmentSchema;
    use BuildsLedgerTables;
    use BuildsPaymentRequestsTable;

    /** Market => currency, and the price of one piece, which uses every decimal the currency has. */
    protected const MARKETS = [
        'SA' => ['SAR', 10.25], 'AE' => ['AED', 11.35], 'QA' => ['QAR', 12.45], 'KW' => ['KWD', 1.125], 'BH' => ['BHD', 1.235], 'OM' => ['OMR', 1.345],
    ];

    protected const TABLES_OF_THE_MONEY = [
        'orders', 'order_details', 'payment_requests', 'order_transactions', 'order_edit_histories', 'refund_requests', 'refund_transactions', 'wallet_transactions',
    ];

    private const SHIPPED = [
        '2021_09_28_025411_create_order_transactions_table', '2021_10_12_083241_add_col_to_order_transaction',
        '2021_10_14_061603_column_update_order_transaction', '2026_01_22_163845_update_order_transactions_amount_columns',
        '2022_02_14_114359_create_refund_requests_table', '2026_01_22_164519_update_refund_requests_amount_column',
        '2022_02_15_121410_create_refund_transactions_table', '2022_03_01_121420_add_refund_id_to_refund_transactions_table',
        '2026_01_22_164609_update_refund_transactions_amount_column', '2026_12_05_100000_add_original_payment_to_refund_transactions_table',
        '2026_01_11_211839_create_order_edit_histories_table', '2026_01_13_165849_add_edited_status_to_orders_table',
        '2026_01_20_152719_add_edit_amounts_to_orders_table', '2025_08_27_213749_add_total_tax_amount_column_to_orders_table',
        '2026_11_26_100000_add_storefront_snapshot_to_orders_table', '2026_11_27_100000_add_order_currency_to_order_money_rows',
        '2026_12_03_100000_add_order_money_to_refund_tables', '2027_03_09_110000_add_storefront_country_to_payment_requests_table',
    ];

    protected function buildTheOrderMoneyWorld(): void
    {
        $this->buildCoreSchema();
        $this->createWalletAndLoyaltyLedgers();
        $this->createPaymentRequestsTable(fresh: true);

        // From the installation dump, like the rest of `orders`: no migration here creates them.
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('transaction_ref', 100)->nullable()->index();
            $table->decimal('discount_amount', 40, 20)->default(0);
            $table->decimal('extra_discount', 40, 20)->default(0);
            $table->string('extra_discount_type')->nullable();
            $table->decimal('refer_and_earn_discount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
        });

        foreach (self::SHIPPED as $migration) {
            $this->shippedMigration($migration)->up();
        }

        DB::table('currencies')->insert(['id' => 1, 'code' => 'SAR', 'name' => 'Riyal', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->insert([['type' => 'system_default_currency', 'value' => '1'], ['type' => 'decimal_point_settings', 'value' => '2']]);
    }

    /** The oldest migrations are named classes and not objects a file returns. */
    private function shippedMigration(string $migration): object
    {
        $class = Str::studly(preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $migration));
        $file = database_path("migrations/{$migration}.php");
        $returned = class_exists($class, false) ? null : require $file;

        return is_object($returned) ? $returned : new $class();
    }

    /** Six markets that sold, delivered, edited and gave back, with nothing wrong in any of them. */
    protected function sixMarketsWithNothingWrong(): void
    {
        foreach (array_keys(self::MARKETS) as $index => $market) {
            $first = ($index + 1) * 100;
            $this->aCardSale(id: $first + 1, market: $market);
            $this->delivered($first + 1);
            $this->refundedToTheWallet(orderId: $first + 1);
            $this->aSale(id: $first + 2, market: $market, facts: ['payment_method' => 'cash_on_delivery']);
            $this->delivered($first + 2);
            $this->aCardSale(id: $first + 3, market: $market);
            $this->aSale(id: $first + 4, market: $market, facts: ['payment_method' => 'cash_on_delivery']);
            $this->aSale(id: $first + 5, market: $market, facts: ['payment_method' => 'pay_by_wallet', 'payment_status' => 'paid']);
        }

        $this->twoOrdersPaidTogether();
        $this->anEditedOrderWhoseDueWasPaid();
        $this->anEditedOrderGivenSomethingBack();
        $this->aSale(id: 903, market: 'SA', facts: ['order_type' => 'POS', 'payment_method' => 'card', 'payment_status' => 'paid', 'order_status' => 'delivered']);
        $this->aPayment(market: 'SA', amount: 50, reference: 'top-up', hook: 'add_fund_to_wallet_success');
    }

    /**
     * Three pieces on two lines, with a discount, a tax and a delivery.
     *
     * @param array<string, mixed> $facts
     */
    protected function aSale(int $id, string $market, array $facts = [], float $coupon = 0): int
    {
        [$currency, $piece] = self::MARKETS[$market];

        DB::table('orders')->insert($facts + [
            'id' => $id, 'customer_id' => 7, 'order_amount' => self::costOf($market) - $coupon, 'total_tax_amount' => 0.15, 'tax_model' => 'exclude', 'shipping_cost' => 2,
            'discount_amount' => $coupon, 'admin_commission' => 0.3, 'storefront_country' => $market, 'currency_code' => $currency, 'currency_rate' => 1,
        ]);

        foreach ([[$piece, 2, 0.05], [$piece, 1, 0]] as [$price, $quantity, $discount]) {
            DB::table('order_details')->insert(['order_id' => $id, 'price' => $price, 'qty' => $quantity, 'discount' => $discount, 'currency_code' => $currency]);
        }

        return $id;
    }

    protected static function costOf(string $market): float
    {
        return 3 * self::MARKETS[$market][1] - 0.05 + 0.15 + 2;
    }

    protected function aCardSale(int $id, string $market, float $coupon = 0): int
    {
        $this->aPayment(market: $market, amount: self::costOf($market) - $coupon, reference: "ref-{$id}");

        return $this->aSale(id: $id, market: $market, facts: ['payment_method' => 'pay_tabs', 'payment_status' => 'paid', 'transaction_ref' => "ref-{$id}"], coupon: $coupon);
    }

    /** @param array<string, mixed> $facts */
    protected function aPayment(string $market, float $amount, string $reference, string $hook = 'digital_payment_success', array $facts = []): string
    {
        $id = (string) Str::uuid();
        DB::table('payment_requests')->insert($facts + [
            'id' => $id, 'payment_amount' => $amount, 'currency_code' => self::MARKETS[$market][0], 'success_hook' => $hook, 'is_paid' => 1,
            'transaction_id' => $reference, 'storefront_country' => $market, 'additional_data' => '{}',
        ]);

        return $id;
    }

    /** The row a delivery leaves: the whole order when the money came with it, the goods and their tax when it was taken at checkout. */
    protected function delivered(int $orderId): void
    {
        $order = DB::table('orders')->find($orderId);
        $collected = $order->payment_method === 'cash_on_delivery';

        DB::table('orders')->where('id', $orderId)->update(['order_status' => 'delivered', 'payment_status' => 'paid']);
        DB::table('order_transactions')->insert([
            'order_id' => $orderId, 'seller_id' => 1, 'received_by' => 'admin', 'status' => 'disburse', 'currency_code' => $order->currency_code,
            'order_amount' => $collected ? $order->order_amount : $order->order_amount - $order->shipping_cost,
            'admin_commission' => $order->admin_commission, 'tax' => $order->total_tax_amount,
        ]);
    }

    /** One piece of the order given back to the wallet, with the credit that names the refund it pays. */
    protected function refundedToTheWallet(int $orderId): int
    {
        $order = DB::table('orders')->find($orderId);
        $amount = self::MARKETS[$order->storefront_country][1];
        $line = DB::table('order_details')->where('order_id', $orderId)->max('id');
        $refund = DB::table('refund_requests')->insertGetId([
            'order_id' => $orderId, 'order_details_id' => $line, 'customer_id' => 7, 'product_id' => 1, 'refund_reason' => 'damaged', 'status' => 'refunded', 'amount' => $amount,
        ]);
        DB::table('refund_transactions')->insert([
            'order_id' => $orderId, 'refund_id' => $refund, 'payment_method' => 'customer_wallet', 'payment_status' => 'paid', 'amount' => $amount, 'currency_code' => $order->currency_code,
        ]);
        $this->aWalletCredit(amount: $amount, reference: RefundStatusService::REFUND_REFERENCE_PREFIX . $refund);

        return $refund;
    }

    protected function aWalletCredit(float $amount, ?string $reference): void
    {
        DB::table('wallet_transactions')->insert([
            'user_id' => 7, 'transaction_id' => (string) Str::uuid(), 'credit' => $amount, 'debit' => 0, 'balance' => $amount, 'transaction_type' => 'order_refund', 'reference' => $reference,
        ]);
    }

    /** @param array<string, mixed> $facts */
    protected function anEditOf(int $orderId, array $facts): void
    {
        DB::table('order_edit_histories')->insert($facts + ['u_id' => (string) Str::uuid(), 'order_id' => $orderId]);
    }

    /** One checkout of two shops: two orders, one payment for both. */
    private function twoOrdersPaidTogether(): void
    {
        foreach ([905, 906] as $id) {
            $this->aSale(id: $id, market: 'KW', facts: ['payment_method' => 'pay_tabs', 'payment_status' => 'paid', 'transaction_ref' => 'ref-together']);
        }

        $this->aPayment(market: 'KW', amount: 2 * self::costOf('KW'), reference: 'ref-together');
    }

    /** A piece was added after the payment, and its price was paid by a second payment that belongs to the edit and not to the checkout. */
    private function anEditedOrderWhoseDueWasPaid(): void
    {
        $piece = self::MARKETS['KW'][1];
        $this->aCardSale(id: 901, market: 'KW');
        $this->anEditOf(orderId: 901, facts: ['order_due_amount' => $piece, 'order_due_payment_status' => 'paid', 'order_due_transaction_ref' => 'ref-due']);
        $this->aPayment(market: 'KW', amount: $piece, reference: 'ref-due', hook: 'customer_order_edit_pay_due_amount_success');
        DB::table('order_details')->insert(['order_id' => 901, 'price' => $piece, 'qty' => 1, 'discount' => 0]);
        DB::table('orders')->where('id', 901)->update(['order_amount' => self::costOf('KW') + $piece, 'edited_status' => 1]);
        $this->delivered(901);
        DB::table('order_transactions')->where('order_id', 901)->update(['order_amount' => self::costOf('KW') + $piece]);
    }

    /** A line was taken off after the payment, and its price was given back. */
    private function anEditedOrderGivenSomethingBack(): void
    {
        $piece = self::MARKETS['BH'][1];
        $this->aCardSale(id: 902, market: 'BH');
        $this->anEditOf(orderId: 902, facts: ['order_return_amount' => $piece, 'order_return_payment_status' => 'returned']);
        DB::table('order_details')->where('order_id', 902)->where('qty', 1)->delete();
        DB::table('orders')->where('id', 902)->update(['order_amount' => self::costOf('BH') - $piece, 'edited_status' => 1]);
    }
}
