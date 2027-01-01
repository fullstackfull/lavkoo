<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;

/** The reading door. It cannot create, change, cancel or post anything, whatever it is asked. Every read is narrowed to the company of the scope. */
interface ReadsOdoo
{
    /**
     * @param list<array{0: string, 1: string, 2: mixed}|string> $where an Odoo domain
     * @param list<string> $fields
     * @return iterable<RemoteRecord> every page of it; an incomplete read throws, and never ends as a short list
     */
    public function all(OdooScope $scope, string $model, array $where, array $fields): iterable;

    /** @param list<string> $fields */
    public function one(OdooScope $scope, RemoteRef $ref, array $fields): ?RemoteRecord;

    public function count(OdooScope $scope, string $model, array $where): int;

    /** Whether the server of the scope has the model, and all of the fields. @param list<string> $fields */
    public function has(OdooScope $scope, string $model, array $fields = []): bool;
}
