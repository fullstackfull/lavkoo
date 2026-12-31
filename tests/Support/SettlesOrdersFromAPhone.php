<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What an order needs to be delivered, called off, given a rider or paid by a transfer, and an issue to be answered. For a case that built {@see BuildsDailyManagementWorld}. */
trait SettlesOrdersFromAPhone
{
    protected const RIDER = 31;

    protected const RIDER_OF_A_SHOP = 32;

    protected const RIDER_AT_HOME = 33;

    protected function buildWhatSettlingAnOrderNeeds(): void
    {
        foreach (['referral_customers' => ['user_id', 'refer_by', 'delivered_notify'], 'offline_payments' => ['order_id', 'payment_info'], 'support_ticket_convs' => ['support_ticket_id', 'admin_id', 'customer_message', 'admin_message', 'position', 'attachment']] as $table => $columns) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, function (Blueprint $made) use ($columns): void {
                    $made->id();
                    array_walk($columns, static fn (string $column) => $made->text($column)->nullable());
                    $made->timestamps();
                });
            }
        }
        $this->widen(table: 'delivery_men', columns: ['seller_id', 'is_active', 'f_name', 'l_name']);
        $this->widen(table: 'orders', columns: ['seller_id', 'seller_is', 'shipping_responsibility', 'delivery_type', 'delivery_service_name', 'deliveryman_assigned_at', 'payment_note']);
        $this->widen(table: 'support_tickets', columns: ['attachment']);
        foreach ([[self::RIDER, 0, 1, 'Sami'], [self::RIDER_OF_A_SHOP, 9, 1, 'Nabil'], [self::RIDER_AT_HOME, 0, 0, 'Fadi']] as [$id, $shop, $isAtWork, $name]) {
            DB::table('delivery_men')->insert(['id' => $id, 'seller_id' => $shop, 'is_active' => $isAtWork, 'f_name' => $name, 'l_name' => 'Hadi']);
        }
    }

    protected function transfer(): void
    {
        DB::table('orders')->where('id', self::ORDER)->update(['payment_method' => 'offline_payment']);
        DB::table('offline_payments')->updateOrInsert(['order_id' => self::ORDER], ['payment_info' => json_encode(['reference' => 'TR-55'])]);
    }

    /** What the operator read of a transfer, as an operator of its own reads it, so that the one under test holds no more than what it is given. */
    protected function stampOfThePayment(): string
    {
        DB::table('offline_payments')->exists() || $this->transfer();
        $reader = $this->operator(tokenOverrides: ['mfa_method' => 'totp'])['token'];

        return $this->read(token: $reader, path: 'orders/' . self::ORDER . '/offline-payment', query: [])->assertOk()->json('data.stamp');
    }
}
