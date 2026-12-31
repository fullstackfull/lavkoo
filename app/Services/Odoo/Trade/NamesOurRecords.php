<?php

namespace App\Services\Odoo\Trade;

use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;

/** The reference a record of ours carries in Odoo. The engine has the one maker of references; this is the door through which the trade asks it. */
interface NamesOurRecords
{
    public function of(OdooScope $scope, LocalRef $local): string;

    /** What every reference of ours in the company begins with. */
    public function beginning(OdooScope $scope): string;
}
