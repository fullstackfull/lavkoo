<?php

namespace App\Services\Odoo\Documents\Data;

/** The tax of one line as the tax part decided it, and the taxes of Odoo that carry it out. No tax at all is an empty list, and is a decision too. */
final readonly class LineTax
{
    /**
     * @param list<int> $odooTaxIds
     * @param bool $isInThePriceThere whether those taxes of Odoo expect a price with the tax in it
     * @param int|null $position the fiscal position the document is to carry there
     */
    public function __construct(public string $net, public string $tax, public array $odooTaxIds, public bool $isInThePriceThere, public ?int $position = null)
    {
    }
}
