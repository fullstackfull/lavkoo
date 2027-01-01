<?php

namespace App\Services\Odoo\Contracts;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\ShopEvent;

interface Scopes
{
    /** @return list<OdooScope> those in which the domain is open in either direction */
    public function openFor(OdooDomain $domain): array;

    /** The one scope an event belongs to; null where none or more than one answers, and then it waits for a person instead of going to the first. */
    public function of(ShopEvent $event): ?OdooScope;

    public function byId(int $id): ?OdooScope;
}
