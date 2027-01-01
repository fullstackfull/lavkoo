<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Since when the new way of choosing governs a gateway in a market. While it does, a missing assignment means the gateway is not offered.
 *
 * @property string $gateway
 * @property string $market
 * @property bool $is_governed
 * @property array<string, mixed>|null $made
 */
class PaymentGatewayMove extends Model
{
    protected $table = 'payment_gateway_moves';

    protected $guarded = ['id'];

    protected $casts = ['is_governed' => 'boolean', 'made' => 'array', 'moved_at' => 'datetime', 'taken_back_at' => 'datetime'];
}
