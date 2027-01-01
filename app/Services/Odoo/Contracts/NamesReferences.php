<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;

/** What we write into Odoo so that it can be found there again. It names this shop and the scope, so order 100 of two shops in one database are two references. */
interface NamesReferences
{
    /**
     * The same for the same record for good. The version stands in it only when it is asked for: a second version of an order is the same order.
     *
     * @param int $longest what the field in Odoo takes; a reference that would be longer is shortened to a digest that is as steady
     */
    public function referenceOf(OdooScope $scope, LocalRef $local, int $longest = 64, bool $withVersion = false): string;
}
