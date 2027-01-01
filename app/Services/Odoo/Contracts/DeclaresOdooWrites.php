<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\OdooOperation;

/** Names every write one part may make. Tag: `odoo.writes`. A write whose name, model and method are not declared together is refused before anything is sent. */
interface DeclaresOdooWrites
{
    /** @return list<OdooOperation> */
    public function operations(): array;
}
