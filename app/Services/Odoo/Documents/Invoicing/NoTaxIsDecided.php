<?php

namespace App\Services\Odoo\Documents\Invoicing;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Contracts\SaysTheTaxOfALine;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;

/** Stands until the tax part answers: every line is undecided, so no invoice leaves the shop with a tax nobody decided. */
final class NoTaxIsDecided implements SaysTheTaxOfALine
{
    public function of(OdooScope $scope, PaidOrder $order, PaidLine $line, LocalRef $ref): ?LineTax
    {
        return null;
    }
}
