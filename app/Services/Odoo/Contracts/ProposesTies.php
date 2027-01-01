<?php

namespace App\Services\Odoo\Contracts;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\TieProposal;

/** What of the shop is not tied yet and what of Odoo it may be, for the page where a person ties. Tag: `odoo.ties`. It only reads. */
interface ProposesTies
{
    public function domain(): OdooDomain;

    /** The type of the `LocalRef` it proposes for. */
    public function type(): string;

    /** The model of Odoo it is tied to. */
    public function model(): string;

    /**
     * What is not tied yet, those with a proposal first.
     *
     * @param string $search in the name, the code or the number of the shop
     * @return list<TieProposal>
     */
    public function untied(OdooScope $scope, string $search, int $limit): array;

    /** Whether this record of the shop is there and belongs to the scope. It is asked again before every tie. */
    public function mayTie(OdooScope $scope, string $localId, string $localLine): bool;
}
