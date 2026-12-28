<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The tables the file of a customer reads beside the orders: what they told the shop, and the two books of what they hold. A table the world of the test has already stays as it is. */
trait BuildsWhatACustomerSaidAndHolds
{
    protected function buildWhatACustomerSaidAndHolds(): void
    {
        $tables = [
            'reviews' => ['product_id' => 'integer', 'customer_id' => 'integer', 'delivery_man_id' => 'integer', 'order_id' => 'integer', 'comment' => 'text', 'rating' => 'integer', 'status' => 'integer'],
            'support_tickets' => ['customer_id' => 'integer', 'subject' => 'string', 'type' => 'string', 'status' => 'string', 'storefront_country' => 'string'],
            'refund_requests' => ['customer_id' => 'integer', 'order_id' => 'integer', 'order_details_id' => 'integer', 'product_id' => 'integer', 'amount' => 'float', 'status' => 'string', 'refund_reason' => 'text'],
            'wallet_transactions' => ['user_id' => 'integer', 'transaction_id' => 'string', 'credit' => 'float', 'debit' => 'float', 'admin_bonus' => 'float', 'balance' => 'float', 'transaction_type' => 'string', 'reference' => 'string', 'storefront_country' => 'string', 'currency_code' => 'string'],
            'loyalty_point_transactions' => ['user_id' => 'integer', 'transaction_id' => 'string', 'credit' => 'float', 'debit' => 'float', 'balance' => 'float', 'transaction_type' => 'string', 'reference' => 'string', 'storefront_country' => 'string', 'currency_code' => 'string'],
        ];

        foreach ($tables as $name => $columns) {
            if (!Schema::hasTable($name)) {
                Schema::create($name, static function (Blueprint $table) use ($columns): void {
                    $table->id();
                    foreach ($columns as $column => $kind) {
                        $table->{$kind}($column)->nullable();
                    }
                    $table->timestamps();
                });
            }
        }
    }
}
