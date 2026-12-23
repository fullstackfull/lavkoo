<?php

namespace Tests\Support\Refund;

use App\Events\DigitalProductDownloadEvent;
use App\Events\OrderEditDuePaymentEvent;
use App\Events\OrderEditEvent;
use App\Events\OrderEditReturnPaymentEvent;
use App\Events\OrderPlacedEvent;
use App\Events\OrderStatusEvent;
use App\Events\RefundEvent;
use App\Models\Admin;
use App\Models\Seller;
use App\Models\User;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsPanelOrderEditTables;

/**
 * A sale and everything that can happen to its money, through the doors people use: the app's cart and gateway start, the gateway's own success
 * hooks, the order edit and the return on each panel, the due of an edit paid in the app, the refund desk and a cancellation (D1-10).
 *
 * Only the gateway is not there: what a gateway controller writes when the money arrives is written here.
 */
trait SellsPaysEditsAndGivesBack
{
    use BuildsPanelOrderEditTables;
    use CancelsPlacedOrders;

    protected const PAY_THE_DUE = '/api/v1/edit-order/due-payment-by-digital-payment';

    private const SHOP_BEHIND_THE_VENDOR_PANEL = 7;

    protected function buildASaleAndWhatCanHappenToItsMoney(): void
    {
        // What tells people about it is not what is measured here.
        Event::fake([
            DigitalProductDownloadEvent::class, OrderEditDuePaymentEvent::class, OrderEditEvent::class, OrderEditReturnPaymentEvent::class,
            OrderPlacedEvent::class, OrderStatusEvent::class, RefundEvent::class,
        ]);
        $this->buildTheRefundPayoutWorld();
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        $this->createTheTablesTheOrderEditUses();
        $this->buildTheTrail();
        $this->turnCompanyAccountsOn();
        $this->shopSetting('vendor_can_edit_order', 1);
    }

    /** The gateway of this world that takes the currency: Paymob takes riyals and Hyper Pay takes dinars as well. */
    protected static function gatewayThatTakes(string $currency): string
    {
        return $currency === 'KWD' ? 'hyper_pay' : self::GATEWAY;
    }

    /** What an installation has once this change's own migrations have run. */
    protected function theRecordOfPaymentsIsInstalled(): void
    {
        foreach (['2027_03_02_143000_create_order_payment_shares_table.php', '2027_03_02_143100_create_order_payment_returns_table.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
    }

    protected function dropASaleAndWhatCanHappenToItsMoney(): void
    {
        foreach (['order_payment_returns', 'order_payment_shares', 'order_edit_histories', 'audit_logs'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheRefundPayoutWorld();
    }

    /**
     * @param list<float|string> $prices one Saudi product for each, sold by the platform itself or by the shop the vendor panel signs in to
     *
     * @return list<int>
     */
    protected function productsAt(array $prices, string $panel = 'admin', int $shop = self::SHOP_BEHIND_THE_VENDOR_PANEL, string $country = 'SA'): array
    {
        if ($panel === 'vendor' && DB::table('sellers')->where('id', $shop)->doesntExist()) {
            DB::table('sellers')->insert(['id' => $shop, 'f_name' => 'Seller ' . $shop, 'status' => 'approved']);
            DB::table('seller_wallets')->insert(['seller_id' => $shop, 'total_earning' => 0]);
            DB::table('shops')->insert(['seller_id' => $shop, 'author_type' => 'vendor', 'name' => 'Shop ' . $shop]);
            DB::table('shipping_methods')->insert(['creator_id' => $shop, 'creator_type' => 'seller', 'title' => 'By the shop', 'cost' => 0, 'status' => 1]);
        }

        $ids = [];
        foreach ($prices as $price) {
            $ids[] = $id = max(20, (int) DB::table('products')->max('id') + 1);
            DB::table('products')->insert([
                'id' => $id, 'name' => "Product {$id}", 'slug' => "product-{$id}", 'unit_price' => $price, 'storefront_country' => $country,
                'added_by' => $panel === 'vendor' ? 'seller' : 'admin', 'user_id' => $panel === 'vendor' ? $shop : 1,
                'code' => 'SKU-' . $id, 'variation' => '[]', 'images' => '[]', 'thumbnail' => 'x.png', 'category_ids' => '[]', 'discount' => 0,
                'discount_type' => 'flat', 'choice_options' => '[]', 'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude', 'current_stock' => 50,
                'product_type' => 'physical', 'status' => 1, 'request_status' => 1,
            ]);
        }
        $this->forgetWhatWasRemembered();

        return $ids;
    }

    /** The order's lines become these, by product and quantity, on the panel its seller works in: what the order costs moves, and nothing is paid yet. */
    protected function editItTo(int $orderId, array $quantities, string $panel): void
    {
        $lines = [];
        foreach ($quantities as $productId => $quantity) {
            $lines[$productId . '-single-variant'] = ['qty' => $quantity];
        }

        $this->onThePanel($panel)->postJson("/{$panel}/orders/edit-order-product-list-update", ['order_id' => $orderId, 'products' => $lines])
            ->assertOk()->assertJson(['status' => 'success']);
        $this->onThePanel($panel)->postJson("/{$panel}/orders/edit-order-generate", ['order_id' => $orderId])->assertOk()->assertJson(['status' => 'success']);
    }

    /** The panel gives the customer's wallet what the last edit left owing, by the button the order page has for it. */
    protected function giveBackWhatTheEditLeft(int $orderId, string $panel, string $method = 'wallet'): TestResponse
    {
        return $this->onThePanel($panel)->post("/{$panel}/orders/customer-return-amount", [
            'order_id' => $orderId,
            'amount' => DB::table('orders')->where('id', $orderId)->value('edit_return_amount'),
            'order_return_payment_method' => $method,
            'order_return_payment_note' => 'returned after the edit',
        ]);
    }

    /** The customer pays the due of the edit in the app, and the gateway reports that the money arrived. */
    protected function payTheDueByGateway(User $customer, int $orderId, string $transaction, string $currency, int $confirmations = 1): void
    {
        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->postJson(self::PAY_THE_DUE, [
            'order_id' => $orderId, 'payment_method' => self::gatewayThatTakes($currency), 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'current_currency_code' => $currency,
        ])->assertOk();

        $payment = DB::table('payment_requests')->where('is_paid', 0)->sole();
        DB::table('payment_requests')->where('id', $payment->id)->update(['is_paid' => 1, 'transaction_id' => $transaction]);

        request()->replace([]);
        for ($confirmation = 1; $confirmation <= $confirmations; $confirmation++) {
            customer_order_edit_pay_due_amount_success((array) DB::table('payment_requests')->where('id', $payment->id)->first());
        }
    }

    protected function payTheDueFromTheWallet(User $customer, int $orderId): void
    {
        $this->asCustomer($customer->refresh())->withHeader('X-Storefront', 'SA')
            ->postJson('/api/v1/edit-order/due-payment-by-wallet', ['order_id' => $orderId, 'payment_method' => 'wallet'])->assertOk();
    }

    /**
     * What the desk does with each line the customer asks to give back, in turn.
     *
     * @param list<int> $lines ids of `order_details`
     */
    protected function refundThroughTheDesk(User $customer, array $lines, string $country = 'SA'): void
    {
        foreach ($lines as $line) {
            $this->askForRefund($customer, $country, $line);
            $this->refundItThroughTheAdminScreen($this->theRefundOf($line))->assertOk();
        }
    }

    protected function theRefundOf(int $line): int
    {
        return (int) DB::table('refund_requests')->where('order_details_id', $line)->sole()->id;
    }

    /** @return list<int> the order's lines, oldest first */
    protected function linesOf(int $orderId): array
    {
        return DB::table('order_details')->where('order_id', $orderId)->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    protected function cancelIt(int $orderId, string $panel): TestResponse
    {
        return $panel === 'admin' ? $this->moveAsTheAdministrator($orderId, 'canceled') : $this->moveAsTheSeller($orderId, 'canceled');
    }

    /** What the wallet has been credited with, for any reason money of an order comes back, in the unit balances are kept in. */
    protected function creditedTo(User $customer): float
    {
        return (float) DB::table('wallet_transactions')->where('user_id', $customer->id)
            ->whereIn('transaction_type', ['order_refund', 'return_order_amount_by_admin'])->sum('credit');
    }

    /** @return list<array{0: string, 1: string}> what came back out of the payments, each in its own money, as the record holds it */
    protected function whatCameBackOf(int ...$orderIds): array
    {
        return DB::table('order_payment_returns')->whereIn('order_id', $orderIds)->orderBy('id')->get()
            ->map(static fn (object $row): array => [(string) $row->currency, self::money($row->amount, 3)])->all();
    }

    private function onThePanel(string $panel): static
    {
        $this->flushHeaders();
        // A panel serves no storefront; the one the app was served from ended with its own request.
        app()->forgetInstance(StorefrontContext::class);

        return $panel === 'admin'
            ? $this->actingAs(Admin::findOrFail(1), 'admin')
            : $this->actingAs(Seller::findOrFail(self::SHOP_BEHIND_THE_VENDOR_PANEL), 'seller');
    }
}
