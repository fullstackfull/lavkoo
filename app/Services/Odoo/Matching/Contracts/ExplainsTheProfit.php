<?php

namespace App\Services\Odoo\Matching\Contracts;

use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\Data\BridgeLine;

/** A part that knows why the profit of the shop's reports and the profit of the books are not one figure. Tag: `odoo.profit_bridge`. */
interface ExplainsTheProfit
{
    public const TAG = 'odoo.profit_bridge';

    /** @return iterable<BridgeLine> */
    public function lines(OdooScope $scope, MatchingPeriod $period): iterable;
}
