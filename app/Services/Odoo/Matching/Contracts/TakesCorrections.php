<?php

namespace App\Services\Odoo\Matching\Contracts;

use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\Data\Correction;

/** The part that owns a kind of document and corrects it by its own way of working. Tag: `odoo.corrections`. The matching centre never corrects anything itself. */
interface TakesCorrections
{
    public const TAG = 'odoo.corrections';

    /** The kind of {@see \App\Services\Odoo\Contracts\GivesRowsToMatch::kind()} whose documents it owns. */
    public function kind(): string;

    /**
     * Two people agreed to it. The same number of a correction is taken once, however often it is handed over.
     *
     * @return string|null how the part itself calls what it began; null where it cannot take this one
     */
    public function take(OdooScope $scope, Correction $correction): ?string;
}
