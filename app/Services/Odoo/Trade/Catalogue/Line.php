<?php

namespace App\Services\Odoo\Trade\Catalogue;

/** One thing of a product that is sold: a variant, a digital kind, or the product itself where it has none. */
final readonly class Line
{
    /**
     * @param string $key the `type` of a variant, the `variant_key` of a digital kind, empty for the product itself
     * @param array<string, string> $values the attribute (its number, `colours` or `digital_kinds`) => the value: a text, or the code of a colour
     */
    public function __construct(public string $key, public ?string $sku, public string $price, public array $values = [])
    {
    }
}
