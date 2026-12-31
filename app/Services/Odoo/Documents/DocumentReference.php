<?php

namespace App\Services\Odoo\Documents;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;

/** The reference a document carries in Odoo: the shop for good, the scope, what it is and its number. Order 100 of two shops are never one. */
final class DocumentReference
{
    public static function of(OdooScope $scope, LocalRef $local): string
    {
        return implode('-', array_filter([$scope->installation, (string) $scope->id, $local->type, $local->id, $local->line], static fn (string $part): bool => $part !== ''));
    }
}
