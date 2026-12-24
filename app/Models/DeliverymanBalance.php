<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * What one rider earned and holds in one currency that is not the platform's own (i:140).
 *
 * The four figures mean what the four of the same names on {@see DeliverymanWallet} mean, so whatever moves the one moves the other. They are kept as exact
 * decimals, because a dinar has a thousandth.
 *
 * @property int $id Primary
 * @property int $delivery_man_id
 * @property string $currency_code
 * @property string $current_balance
 * @property string $cash_in_hand
 * @property string $pending_withdraw
 * @property string $total_withdraw
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @package App\Models
 */
class DeliverymanBalance extends Model
{
    protected $casts = [
        'id' => 'integer',
        'delivery_man_id' => 'integer',
        'current_balance' => 'decimal:20',
        'cash_in_hand' => 'decimal:20',
        'pending_withdraw' => 'decimal:20',
        'total_withdraw' => 'decimal:20',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $fillable = [
        'delivery_man_id',
        'currency_code',
        'current_balance',
        'cash_in_hand',
        'pending_withdraw',
        'total_withdraw',
    ];
}
