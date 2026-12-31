<?php

namespace App\Services\Odoo\Trade;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;

/** Installation, company, type and number: a partner is one in a company, whatever market the customer bought in. */
final class PlainReferences implements NamesOurRecords
{
    public function of(OdooScope $scope, LocalRef $local): string
    {
        return implode('-', array_filter([$this->beginning($scope) . $local->type, $local->id, $local->line === '' ? '' : substr(sha1($local->line), 0, 8)]));
    }

    public function beginning(OdooScope $scope): string
    {
        return "{$scope->installation}-{$scope->companyId}-";
    }
}
