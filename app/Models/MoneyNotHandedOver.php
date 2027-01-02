<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A record of money given back that a person corrected: nobody had handed it over ({@see \App\Services\Refund\MoneyGivenAnotherWay}).
 *
 * @property int $order_id
 * @property string $source_type one of the names of {@see \App\Services\Refund\GivenBack}
 * @property int $source_id
 * @property string $way what the record said before
 * @property string $amount in the amounts the order is stored in
 */
class MoneyNotHandedOver extends Model
{
    protected $table = 'money_not_handed_over';

    protected $fillable = ['order_id', 'source_type', 'source_id', 'way', 'amount', 'payment_id', 'reason', 'admin_id'];

    protected $casts = ['order_id' => 'integer', 'source_id' => 'integer', 'admin_id' => 'integer'];
}
