<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;

/** Which record here is which record there. One to one within a scope; a second tie of either side is refused and shown to a person. */
interface LinkBook
{
    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef;

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef;

    /** @param array<string, mixed> $agreed the values both sides held at this moment, which is how a later change of both is told from an echo */
    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void;

    /** @return array<string, mixed> */
    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array;
}
