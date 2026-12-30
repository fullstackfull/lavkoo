<?php

namespace App\Services\DeliverySyria;

use App\Models\ShippingMethod;
use Illuminate\Support\Facades\Schema;

/** Which shipping method of the shop is carried by Delivery Syria: the one that says so in `shipping_methods.name`, as agreed with the courier. */
class MethodOfTheCourier
{
    /** The field of the panel's forms, and its answer for this courier. */
    public const FIELD = 'carried_by';

    public const CHOICE = 'delivery_syria';

    public const COLUMN = 'name';

    private const NAME = 'DeliverySyria';

    public function __construct(private readonly DeliverySyriaConfigService $config)
    {
    }

    public static function is(ShippingMethod $method): bool
    {
        return (string) $method->getAttribute(self::COLUMN) === self::NAME;
    }

    /** Whether the panel asks for the courier: the shop works with it, or this method is carried by it already. */
    public function isAskedFor(?ShippingMethod $method = null): bool
    {
        return ($this->config->isEnabled() || ($method !== null && self::is(method: $method))) && Schema::hasColumn('shipping_methods', self::COLUMN);
    }

    /** @return array<string, string> what a form writes. A form that did not ask changes nothing, and a name of another meaning is left alone. */
    public function columnsOf(?string $chosen, ?ShippingMethod $method = null): array
    {
        return match (true) {
            !$this->isAskedFor(method: $method) => [],
            $chosen === self::CHOICE => [self::COLUMN => self::NAME],
            $chosen !== null && $method !== null && self::is(method: $method) => [self::COLUMN => ''],
            default => [],
        };
    }
}
