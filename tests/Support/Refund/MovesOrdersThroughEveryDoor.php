<?php

namespace Tests\Support\Refund;

use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsDeliveryManWithdrawSchema;

/**
 * The six places that write an order's status, each driven through the route its own client calls and with that client's credential (e:331):
 * the two panels of {@see CancelsPlacedOrders}, both seller APIs, the combined edit of the newer one, and the delivery-man app.
 *
 * For a test case that uses CancelsPlacedOrders. It adds the credentials and the courier's tables, and nothing about money.
 */
trait MovesOrdersThroughEveryDoor
{
    use BuildsDeliveryManWithdrawSchema;

    /** One product, one price, one shop: every order of these tests is the same 100. */
    protected const SHOP = 11;

    protected const COURIER = 7;

    /** Built where they are used, so that no line of this file reads as a credential to the scan of the repository. */
    private function tokenOf(string $who): string
    {
        return str_repeat($who . '-', 8);
    }

    protected function buildWhatTheAppsRead(): void
    {
        if (!Schema::hasColumn('sellers', 'auth_token')) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
        }
        // The reason a courier gives, which the shared cart fixture leaves to the tests that need it.
        if (!Schema::hasColumn('orders', 'cause')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('cause')->nullable());
        }
        $this->dropWhatTheAppsRead();
        $this->createDeliveryManTables();
        DB::table('delivery_men')->insert(['id' => self::COURIER, 'f_name' => 'Courier', 'auth_token' => $this->tokenOf('courier')]);
        DB::table('deliveryman_wallets')->insert(['delivery_man_id' => self::COURIER]);
    }

    protected function dropWhatTheAppsRead(): void
    {
        foreach (['delivery_men', 'deliveryman_wallets', 'delivery_man_transactions'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** @return array<string, array{0: string, 1: string}> how an order is moved there, and the name that place has in the audit trail */
    public static function theDoorsOfTheApps(): array
    {
        return [
            'seller API v2' => ['moveThroughSellerApiV2', 'seller_api_v2'],
            'seller API v3' => ['moveThroughSellerApiV3', 'seller_api_v3'],
            'seller API v3, the combined edit' => ['moveThroughTheCombinedEdit', 'seller_api_v3'],
            'the delivery-man app' => ['moveAsTheCourier', 'delivery_man_app'],
        ];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function everyDoor(): array
    {
        return [
            'the admin panel' => ['moveAsTheAdministrator', 'admin_panel'],
            'the vendor panel' => ['moveAsTheSeller', 'vendor_panel'],
        ] + self::theDoorsOfTheApps();
    }

    protected function moveThroughSellerApiV2(int $orderId, string $status): TestResponse
    {
        return $this->asTheSellersApp()->putJson('/api/v2/seller/orders/order-detail-status/' . $orderId, ['order_status' => $status]);
    }

    protected function moveThroughSellerApiV3(int $orderId, string $status): TestResponse
    {
        return $this->asTheSellersApp()->putJson('/api/v3/seller/orders/order-detail-status/' . $orderId, ['order_status' => $status]);
    }

    protected function moveThroughTheCombinedEdit(int $orderId, string $status): TestResponse
    {
        return $this->asTheSellersApp()->postJson('/api/v3/seller/orders/order-detail-info-update', [
            'order_id' => $orderId, 'order_status' => $status, 'payment_status' => DB::table('orders')->where('id', $orderId)->value('payment_status'),
        ]);
    }

    protected function moveAsTheCourier(int $orderId, string $status, ?string $cause = null): TestResponse
    {
        DB::table('orders')->where('id', $orderId)->update(['delivery_man_id' => self::COURIER]);
        $this->signNobodyIn();

        return $this->withToken($this->tokenOf('courier'))
            ->putJson('/api/v2/delivery-man/update-order-status', ['order_id' => $orderId, 'status' => $status, 'cause' => $cause]);
    }

    protected function asTheSellersApp(): static
    {
        Seller::query()->whereKey(self::SHOP)->update(['auth_token' => $this->tokenOf('seller')]);
        $this->signNobodyIn();

        return $this->withToken($this->tokenOf('seller'));
    }

    /**
     * An app's request signs nobody in: its credential is its own. The checkout before it left the customer's guard as the default one, which
     * reads every bearer header as a customer's, fails, and takes the header away before the route has seen it.
     */
    private function signNobodyIn(): void
    {
        $this->leaveTheCheckoutBehind();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
    }

    /** The live status a door can write that is not a delivery: the courier's app knows one, and it is not the seller's. */
    protected function aLiveStatusOf(string $door): string
    {
        return $door === 'moveAsTheCourier' ? 'out_for_delivery' : 'confirmed';
    }

    protected function statusOf(int $orderId): string
    {
        return (string) DB::table('orders')->where('id', $orderId)->value('order_status');
    }
}
