<?php

namespace Tests\Feature\Odoo\StockAndOrders\Support;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooPolicy;
use App\Models\OdooSetAside;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Engine\TellingRun;
use App\Services\Odoo\StockAndOrders\Orders\RecordsSales;
use App\Services\Odoo\StockAndOrders\Orders\SalePolicy;
use App\Services\Odoo\StockAndOrders\Support\Refs;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Orders of the shop with the amounts a checkout writes, and an Odoo they may be told to. */
trait TellsOfOrders
{
    use SharesStockWithOdoo;

    protected const DISCOUNT = 901;

    protected const SHIPPING = 902;

    protected const CUSTOMER = 1;

    protected const PARTNER = 31;

    protected const TAX = 4;

    protected const REMOTE_TAX = 41;

    protected function giveOrdersTheirAmounts(): void
    {
        Schema::table('orders', static function (Blueprint $table): void {
            foreach (['discount_amount', 'extra_discount', 'refer_and_earn_discount', 'total_tax_amount', 'edit_due_amount', 'edit_return_amount'] as $amount) {
                $table->decimal($amount, 40, 20)->default(0);
            }
            foreach (['extra_discount_type', 'storefront_country', 'currency_code', 'third_party_delivery_tracking_id', 'delivery_service_name', 'tax_model'] as $word) {
                $table->string($word)->nullable();
            }
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->unsignedBigInteger('shipping_address')->nullable();
        });
        Schema::create('order_taxes', static function (Blueprint $table): void {
            $table->id();
            $table->integer('order_id')->nullable();
            $table->integer('tax_id');
            $table->string('tax_on')->default('basic');
            $table->integer('quantity')->default(1)->nullable();
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
            $table->double('before_tax_amount')->default(0);
        });
    }

    protected function shareOrdersWithOdoo(array $settings = []): void
    {
        $this->shareStockWithOdoo();
        $this->giveOrdersTheirAmounts();
        $this->odoo->put('res.currency', ['name' => 'KWD'], 3);
        $this->odoo->put('res.partner', ['name' => 'A customer'], self::PARTNER);
        $this->odoo->put('account.tax', ['amount' => 5.0, 'price_include' => false], self::REMOTE_TAX);
        $this->salesPolicy($settings);
        $links = app(LinkBook::class);
        $links->tie($this->scope, Refs::customer(id: self::CUSTOMER), new RemoteRef(model: Refs::PARTNER, id: self::PARTNER));
        $links->tie($this->scope, Refs::tax(id: self::TAX), new RemoteRef(model: Refs::TAX, id: self::REMOTE_TAX));
    }

    protected function salesPolicy(array $settings = [], ?OdooScope $scope = null, array $more = []): OdooPolicy
    {
        return $this->setOdooPolicy($scope ?? $this->scope, OdooDomain::Sales, SyncDirection::Both, $more + ['settings' => $settings + [
            SalePolicy::DISCOUNT_PRODUCT => self::DISCOUNT, SalePolicy::SHIPPING_PRODUCT => self::SHIPPING, SalePolicy::GUEST => 32, SalePolicy::MARKETPLACE_CUSTOMER => 33, SalePolicy::UNRECORDED_TAX => SalePolicy::NO_TAX,
        ]]);
    }

    /**
     * Two at 1.250, 0.200 off the line and a coupon of 0.115, five in a hundred of the 2.185 that is left (0.10925, which the shop keeps as 0.109), and 1.000 for the delivery: 3.294.
     */
    protected function place(int $orderId = 100, array $order = [], array $line = []): int
    {
        $line += ['product_id' => self::PRODUCT, 'qty' => 2, 'price' => '1.250', 'discount' => '0.200', 'tax' => '0.109', 'variant' => ''];
        DB::table('orders')->insert($order + [
            'id' => $orderId, 'customer_id' => self::CUSTOMER, 'order_status' => 'pending', 'payment_status' => 'unpaid', 'order_amount' => '3.294', 'discount_amount' => '0.115', 'shipping_cost' => '1.000',
            'total_tax_amount' => '0.109', 'storefront_country' => 'KW', 'currency_code' => 'KWD', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_details')->insert($line + ['order_id' => $orderId, 'is_stock_decreased' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_taxes')->insert(['order_id' => $orderId, 'tax_id' => self::TAX, 'quantity' => $line['qty'], 'tax_rate' => 5, 'tax_amount' => $line['tax'], 'before_tax_amount' => 2.3]);
        DB::table('products')->where('id', $line['product_id'])->decrement('current_stock', $line['qty']);
        $this->moved($orderId);

        return $orderId;
    }

    protected function change(int $orderId, array $order = [], array $line = []): void
    {
        $this->travel(2)->seconds();
        DB::table('orders')->where('id', $orderId)->update($order + ['updated_at' => now()]);
        if ($line !== []) {
            DB::table('order_details')->where('order_id', $orderId)->update($line);
        }
        $this->moved($orderId);
    }

    protected function moved(int $orderId): void
    {
        app(RecordsSales::class)->orderMoved(orderId: $orderId);
    }

    /** @return array<string, int> */
    protected function tell(): array
    {
        return app(TellingRun::class)->run();
    }

    /** @return array<string, mixed>|null the sale of an order in Odoo, with its number */
    protected function saleOf(LocalRef $of, ?OdooScope $scope = null): ?array
    {
        $id = app(LinkBook::class)->remoteOf($scope ?? $this->scope, $of, Refs::SALE)?->id;

        return $id === null ? null : ['id' => $id] + $this->odoo->records['sale.order'][$id];
    }

    protected function reasonAside(string $subject = 'order:100'): ?string
    {
        return OdooSetAside::query()->where(['subject' => $subject, 'state' => OdooSetAside::OPEN])->value('reason');
    }

    protected function lastReason(): ?string
    {
        return OdooEvent::query()->latest('id')->value('reason');
    }
}
