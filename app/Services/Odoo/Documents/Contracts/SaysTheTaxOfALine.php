<?php

namespace App\Services\Odoo\Documents\Contracts;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Data\LineTax;
use App\Services\Odoo\Documents\Data\PaidLine;
use App\Services\Odoo\Documents\Data\PaidOrder;

/** Asks the tax part for the tax of one line. Null is "not decided", and then the document waits: it is never zero. */
interface SaysTheTaxOfALine
{
    public function of(OdooScope $scope, PaidOrder $order, PaidLine $line, LocalRef $ref): ?LineTax;
}
