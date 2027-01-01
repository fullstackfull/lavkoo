<?php

namespace App\Models;

use App\Services\Payments\Engine\Data\GatewayAbility;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** One version of what a gateway can do in one country, as a person wrote it. Never changed: what is different is the next version. */
class PaymentGatewayAbility extends Model
{
    protected $table = 'payment_gateway_abilities';

    protected $guarded = ['id'];

    protected $casts = [
        'version' => 'integer',
        'order_countries' => 'array',
        'currencies' => 'array',
        'channels' => 'array',
        'products' => 'array',
        'is_withdrawn' => 'boolean',
        'written_by' => 'integer',
        'approved_by' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('A version of an ability is written once.'));
    }

    public function toAbility(): GatewayAbility
    {
        return new GatewayAbility(
            gateway: $this->gateway,
            country: $this->country_code,
            region: $this->region ?: null,
            orderCountries: $this->order_countries ?? [],
            currencies: $this->currencies ?? [],
            channels: $this->channels ?? [],
            protocol: $this->protocol,
            source: $this->source,
            provedOn: $this->proved_on === null ? null : substr((string) $this->proved_on, 0, 10),
            products: $this->products ?? [],
            isWithdrawn: $this->is_withdrawn,
            version: $this->version,
            id: $this->id,
        );
    }
}
