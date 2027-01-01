<?php

namespace App\Services\Odoo\Matching\Contracts;

use App\Services\Odoo\Data\OdooScope;

/**
 * A source of rows with a switch of its own. What is switched off is named as such: it is not asked, keeps no month open, and is never counted as agreement.
 * Without this a source that gives nothing because it is off counts as not read.
 */
interface MayBeSwitchedOff
{
    public function isOnFor(OdooScope $scope): bool;
}
