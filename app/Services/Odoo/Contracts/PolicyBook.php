<?php

namespace App\Services\Odoo\Contracts;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Services\Odoo\Data\OdooScope;

/** What was decided for a scope, after every switch above it. Read again at the moment of the work, and never kept with a queued job. */
interface PolicyBook
{
    public function direction(OdooScope $scope, OdooDomain $domain, ?string $field = null): SyncDirection;

    /** `shop`, `odoo`, or `ask` where both changed the same field since they last agreed. */
    public function decidesOn(OdooScope $scope, OdooDomain $domain, string $field): string;

    /** The first day whose records are kept in step; null while nobody named one, and then nothing is. */
    public function startsOn(OdooScope $scope, OdooDomain $domain): ?string;

    /** What a domain is set to beyond this: a journal, a warehouse, a price list, when an invoice is made. */
    public function setting(OdooScope $scope, OdooDomain $domain, string $name): mixed;
}
