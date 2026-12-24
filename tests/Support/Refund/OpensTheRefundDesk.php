<?php

namespace Tests\Support\Refund;

use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\DrivesTheAdminRefund;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\Support\Wallet\WalletTables;

/**
 * The order, the refund request and the wallet of {@see RefundFlows} in a shop that keeps its money in riyals, with two employees of the
 * orders module in front of them: what every door of the order screens that gives a customer money back is driven on (G-14).
 *
 * One asks and the other answers. Neither is the master account, so what they may do is what their role says.
 */
trait OpensTheRefundDesk
{
    use DrivesTheAdminRefund;
    use TellsHowACriticalChangeWaits;

    protected const ANOTHER_ORDER = 11;

    protected const ANOTHER_LINE = 21;

    protected const ANOTHER_REFUND = 31;

    private const ORDERS_ROLE = 2;

    private const THE_ONE_WHO_ASKS = 2;

    private const THEIR_COLLEAGUE = 3;

    protected function openTheRefundDesk(): void
    {
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        WalletTables::setSetting('system_default_currency', (string) WalletTables::addCurrency('SAR', 1));
        $this->addTheRefundingAdmin();
        DB::table('admin_roles')->insert(['id' => self::ORDERS_ROLE, 'name' => 'Orders', 'module_access' => json_encode(['orders']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => self::THE_ONE_WHO_ASKS, 'name' => 'Orders admin', 'email' => 'orders@example.test', 'admin_role_id' => self::ORDERS_ROLE],
            ['id' => self::THEIR_COLLEAGUE, 'name' => 'Another orders admin', 'email' => 'more-orders@example.test', 'admin_role_id' => self::ORDERS_ROLE],
        ]);
        $this->letTheAdministratorsIn();
        Event::fake();
    }

    protected function theOneWhoAsks(): int
    {
        return self::THE_ONE_WHO_ASKS;
    }

    protected function theSecondPerson(): int
    {
        return self::THEIR_COLLEAGUE;
    }

    /** From this amount a refund in the currency needs a second person; the order of {@see RefundFlows} is worth 100. */
    protected function aSecondPersonApprovesFrom(int|float|string $amount, string $currency = 'sar'): void
    {
        $this->theShopSets('second_approver_refund_amount_' . $currency, $amount);
    }

    /** Another order like the first one, with its line and its edit history: what happens to one of them does not happen to the other. */
    protected function anotherOrderLikeIt(): void
    {
        $order = (array) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->first();
        $line = (array) DB::table('order_details')->where('id', RefundFlows::ORDER_DETAILS_ID)->first();

        DB::table('orders')->insert(['id' => self::ANOTHER_ORDER] + $order);
        DB::table('order_details')->insert(['id' => self::ANOTHER_LINE, 'order_id' => self::ANOTHER_ORDER] + $line);

        foreach (DB::table('order_edit_histories')->where('order_id', RefundFlows::ORDER_ID)->get() as $history) {
            DB::table('order_edit_histories')->insert(['id' => null, 'order_id' => self::ANOTHER_ORDER] + (array) $history);
        }
    }

    /** The order says which market it was sold in and in which currency, as an order of a storefront that trades in its own money does. */
    protected function theOrderWasSoldIn(string $market, string $currency): void
    {
        (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        app()->forgetInstance(OrderStorefrontSnapshot::class);
        WalletTables::addCurrency($currency, 1);
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)
            ->update([OrderStorefrontSnapshot::COLUMN => $market, 'currency_code' => $currency, 'currency_rate' => 1]);
    }

    /** @return array{amount: float, currency: string, country: string|null} what the second person is told the last request is worth, and where */
    protected function whatTheLastRequestIsWorth(): array
    {
        $request = $this->theLastRequest();

        return ['amount' => (float) $request->amount, 'currency' => (string) $request->currency, 'country' => $request->country];
    }
}
