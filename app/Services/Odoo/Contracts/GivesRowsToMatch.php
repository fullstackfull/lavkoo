<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\OdooScope;

/** One part's records of its events, from every side it can read, for the matching centre. Tag: `odoo.matching`. It only reads. */
interface GivesRowsToMatch
{
    /** `orders`, `supplier_bills`, `channel_settlements`, `expenses`: one level of comparison. */
    public function kind(): string;

    /** @return list<string> the sides without which this kind is never called matched */
    public function needsSides(): array;

    /** @return iterable<MatchingRow> */
    public function rows(OdooScope $scope, MatchingPeriod $period): iterable;

    /** @return iterable<MatchingRow> everything that hangs on one record of the shop: the chain shown under "documents and matching" */
    public function rowsOf(OdooScope $scope, LocalRef $local): iterable;
}
