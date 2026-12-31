<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How the money of one cancelled order went back to its customer: into the wallet, or by hand the way a person says. One row an order, written once.
 *
 * @property int $order_id
 * @property string $way one of {@see \App\Services\Refund\MoneyOwedAfterACancellation::WAYS}, or the wallet's own
 * @property float $amount in the amounts the order is stored in
 */
class CancellationReturn extends Model
{
    protected $fillable = ['order_id', 'way', 'amount', 'note', 'admin_id'];

    protected $casts = ['order_id' => 'integer', 'amount' => 'float', 'admin_id' => 'integer'];
}
