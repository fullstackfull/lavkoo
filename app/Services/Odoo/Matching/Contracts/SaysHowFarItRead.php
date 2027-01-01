<?php

namespace App\Services\Odoo\Matching\Contracts;

use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\Data\SideRead;

/**
 * A source of rows that can also say how far each of its sides was read. Without it a needed side that gave no row counts as not read, because an empty
 * list and an unread one look alike.
 */
interface SaysHowFarItRead
{
    /** @return list<SideRead> asked after `rows()` was read to its end */
    public function read(OdooScope $scope, MatchingPeriod $period): array;
}
