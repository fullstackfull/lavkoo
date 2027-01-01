<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How a gateway is offered. An empty market, currency or channel means every one of them; the row that names more speaks before one that names less, and an
 * off is an off wherever it stands.
 *
 * @property string $gateway
 * @property string $market
 * @property string $currency
 * @property string $channel
 * @property bool $is_on
 * @property string|null $environment said by the row of the market
 * @property array<string, string>|null $names by language
 * @property int|null $position the smaller first
 * @property bool $is_default
 */
class PaymentGatewayOffer extends Model
{
    protected $table = 'payment_gateway_offers';

    protected $guarded = ['id'];

    protected $casts = ['is_on' => 'boolean', 'names' => 'array', 'position' => 'integer', 'is_default' => 'boolean'];

    public function covers(string $currency, string $channel): bool
    {
        return in_array($this->currency, ['', $currency], true) && in_array($this->channel, ['', $channel], true);
    }

    /** How much of a payment it names: the market before the channel, and the channel before the currency. */
    public function weight(): int
    {
        return ($this->market !== '' ? 4 : 0) + ($this->channel !== '' ? 2 : 0) + ($this->currency !== '' ? 1 : 0);
    }
}
