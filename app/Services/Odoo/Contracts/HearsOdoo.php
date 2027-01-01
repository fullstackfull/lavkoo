<?php

namespace App\Services\Odoo\Contracts;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;

/** Takes the records of one model of Odoo into the shop. Tag: `odoo.hears`. */
interface HearsOdoo
{
    public function domain(): OdooDomain;

    public function model(): string;

    /** @return list<string> */
    public function fields(OdooScope $scope): array;

    /** @return list<array{0: string, 1: string, 2: mixed}|string> what of the model belongs to this shop beyond doubt */
    public function where(OdooScope $scope): array;

    /** @return list<string> models whose change does not touch the `write_date` of this one, by the field of theirs that names it: `model:field` */
    public function alsoChangesWith(): array;

    /** Says what would happen and changes nothing: the preview before a first import. */
    public function preview(OdooScope $scope, RemoteRecord $record): InboundResult;

    /** Takes it in. Tells no customer, sends no parcel, holds no stock and earns nobody a commission for a record older than the start of its domain. */
    public function take(OdooScope $scope, RemoteRecord $record): InboundResult;
}
