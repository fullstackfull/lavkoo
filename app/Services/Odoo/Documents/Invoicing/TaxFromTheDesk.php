<?php

namespace App\Services\Odoo\Documents\Invoicing;

use App\Models\Order;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Taxes\Sources\OrderTaxes;
use App\Services\Odoo\Taxes\Ties\TaxesOfADocument;

/** The tax of a line as the tax part decided it. What it holds back is held back here with its own word, and is never zero. */
class TaxFromTheDesk implements SaysTheTaxOfALine
{
    private const NOBODY_ASKED = 'tax_never_asked';

    public function __construct(private readonly TaxesOfADocument $taxes, private readonly OrderTaxes $sales)
    {
    }

    public function of(OdooScope $scope, PaidOrder $order, PaidLine $line, LocalRef $ref): ?LineTax
    {
        $decided = $this->taxes->of($scope, OrderTaxes::TYPE, (string) $order->id);
        if ($decided['held'] === self::NOBODY_ASKED) {
            // Asked now, where the company lets the tax part decide. Where it does not, the answer stays the same.
            $this->sales->decide(Order::query()->with('details')->findOrFail($order->id));
            $decided = $this->taxes->of($scope, OrderTaxes::TYPE, (string) $order->id);
        }
        if ($decided['held'] !== null) {
            throw new DocumentWaits(reason: DocumentWaits::TAX_NOT_DECIDED, about: $decided['held']);
        }
        $tax = $decided['lines'][$line->kind === PaidLine::SHIPPING ? OrderTaxes::SHIPPING_LINE : $line->line] ?? null;

        return $tax === null ? null : new LineTax(
            net: $tax['net'],
            tax: $tax['tax'],
            odooTaxIds: $tax['tax_ids'],
            isInThePriceThere: $tax['includes_tax_there'] === true,
            position: $decided['position'],
        );
    }
}
