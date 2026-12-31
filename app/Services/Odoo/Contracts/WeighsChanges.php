<?php

namespace App\Services\Odoo\Contracts;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\WeighedChanges;

/** Tells an echo from a change, field by field, by the values both sides held when they last agreed. */
interface WeighsChanges
{
    /**
     * Fields that only one side changed go the way their policy lets them. A field that both changed goes to the side that decides on it, and where nobody was named it is
     * written down as a conflict with both values and is changed on neither side.
     *
     * @param array<string, mixed> $here the values of the shop, by the names of the fields in Odoo
     * @param array<string, mixed> $there as Odoo answered them; only fields that stand in both are weighed
     */
    public function weigh(OdooScope $scope, OdooDomain $domain, LocalRef $local, RemoteRef $remote, array $here, array $there): WeighedChanges;
}
