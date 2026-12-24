<?php

namespace Tests\Support\Refund;

use App\Models\Admin;
use App\Models\Seller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsTheRefundPayoutWorld;

/**
 * Orders paid from the wallet at the checkout the app calls, and cancelled through the routes the two panels post to, so that what a
 * cancellation gives back is measured against what the wallet was really debited (e:331).
 *
 * For a test case that extends ApiAddressTestCase and whose checkout already has its tables. What is added here is what a PANEL reads on
 * top of them: the refund desk and its administrator, what an order edit leaves behind, and the audit trail, each from the owner it has.
 */
trait CancelsPlacedOrders
{
    use BuildsAuditLogTable;
    use BuildsTheRefundPayoutWorld;

    protected const PLACE_FROM_THE_WALLET = '/api/v1/customer/order/place-by-wallet';

    protected function buildWhatACancellationReads(): void
    {
        $this->buildTheRefundTables();
        $this->buildTheAdminRefundDesk();
        $this->addTheOrderEditColumns();
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        // Where an order was sold and in what, which the audit line files itself under. A world of several storefronts has it already.
        if (!Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN)) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        }
        // The flag the stock restore flips on each line, as 2021_04_17_134848 declares it and the shared cart fixture does not.
        if (!Schema::hasColumn('order_details', 'is_stock_decreased')) {
            Schema::table('order_details', static fn (Blueprint $table) => $table->boolean('is_stock_decreased')->default(1));
        }
        DB::table('admin_wallets')->updateOrInsert(['admin_id' => 1], ['inhouse_earning' => 0]);
        $this->theWalletTakesRefunds();
        $this->buildTheTrail();
    }

    protected function dropWhatACancellationReads(): void
    {
        Schema::dropIfExists('order_edit_histories');
        Schema::dropIfExists('audit_logs');
        $this->dropTheRefundTables();
        $this->dropTheAdminRefundDesk();
        AuditLogger::forget();
    }

    /** The trail in the shape the platform has it, with the market each line concerns. */
    protected function buildTheTrail(): void
    {
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        AuditLogger::forget();
    }

    protected function underRule(string $rule): void
    {
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => $rule]);
    }

    /** @return array<string, array{0: string}> the two answers that cover an order no till sold */
    public static function bothOptions(): array
    {
        return [
            'option A' => [WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION],
            'option C' => [WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY],
        ];
    }

    /** A shop of its own, the one product it sells at that price, and that product in the customer's cart. */
    protected function putInTheCartFromTheShopOf(User $customer, int $seller, float $price): void
    {
        DB::table('sellers')->insert(['id' => $seller, 'f_name' => 'Seller ' . $seller, 'status' => 'approved']);
        DB::table('seller_wallets')->insert(['seller_id' => $seller]);
        DB::table('shops')->insert(['seller_id' => $seller, 'author_type' => 'vendor', 'name' => 'Shop ' . $seller]);
        DB::table('products')->insert([
            'id' => $seller, 'name' => 'Product ' . $seller, 'added_by' => 'seller', 'user_id' => $seller, 'unit_price' => $price,
            'current_stock' => 10,
        ]);
        DB::table('carts')->insert([
            'customer_id' => $customer->id, 'is_guest' => false, 'cart_group_id' => 'cart-' . $seller, 'product_id' => $seller, 'quantity' => 1,
            'price' => $price, 'seller_id' => $seller, 'seller_is' => 'seller', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'cart-' . $seller, 'shipping_method_id' => 1, 'shipping_cost' => 0]);
    }

    /** @return list<int> the orders the wallet checkout wrote, in the order of their ids */
    protected function payFromTheWallet(User $customer, array $headers = []): array
    {
        return $this->asCustomer($customer)->withHeaders($headers)->getJson(self::PLACE_FROM_THE_WALLET)->assertOk()->json('order_ids');
    }

    protected function moveAsTheAdministrator(int $orderId, string $status): TestResponse
    {
        $this->leaveTheCheckoutBehind();

        return $this->actingAs(Admin::findOrFail(1), 'admin')->postJson('/admin/orders/status', ['id' => $orderId, 'order_status' => $status]);
    }

    /** The seller moves an order of their own, and nobody else's: the panel looks no other up. */
    protected function moveAsTheSeller(int $orderId, string $status): TestResponse
    {
        $seller = Seller::findOrFail(DB::table('orders')->where('id', $orderId)->value('seller_id'));
        $this->leaveTheCheckoutBehind();

        return $this->actingAs($seller, 'seller')->postJson('/vendor/orders/status', ['id' => $orderId, 'order_status' => $status]);
    }

    /**
     * A panel's request serves no storefront, and the web server gives it a container and a session of its own. One test process hands it
     * whatever the checkout left, and a panel that still served the customer's storefront would count money in that market's unit.
     */
    protected function leaveTheCheckoutBehind(): void
    {
        $this->flushHeaders();
        $this->flushSession();
        app()->forgetInstance(StorefrontContext::class);
    }

    /** What the checkout took from this customer's wallet, over every debit it made. */
    protected function debitedFrom(User $customer): float
    {
        return (float) DB::table('wallet_transactions')->where('user_id', $customer->id)->sum('debit');
    }

    /**
     * What cancelling this customer's orders paid into their wallet: a pair for every ledger row, so that one order paid back twice is two of them.
     *
     * @return list<array{0: string, 1: float}> the reference and the credit, oldest first
     */
    protected function givenBackTo(User $customer): array
    {
        return DB::table('wallet_transactions')
            ->where('user_id', $customer->id)
            ->where('transaction_type', 'order_refund')
            ->where('reference', 'like', '%order_cancel_%')
            ->orderBy('id')
            ->get(['reference', 'credit'])
            ->map(static fn (object $row): array => [$row->reference, (float) $row->credit])
            ->all();
    }
}
