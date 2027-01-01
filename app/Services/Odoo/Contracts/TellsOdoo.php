<?php

namespace App\Services\Odoo\Contracts;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;

/** Turns an event of the shop into steps in Odoo. Tag: `odoo.tells`. */
interface TellsOdoo
{
    public function domain(): OdooDomain;

    /** @return list<string> names of events */
    public function hears(): array;

    /**
     * The steps in their order. Each is kept once it is done, and the work goes on from the first that is not: the steps after a lost answer are not tried.
     *
     * @return iterable<OdooWrite> read one by one, so that a step may use what the one before it brought back
     */
    public function steps(OdooScope $scope, ShopEvent $event): iterable;
}
