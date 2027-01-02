<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\WriteAnswer;

/** The writing door. It takes a named operation of ours and never the name of a model or a method from a request. */
interface WritesToOdoo
{
    /**
     * Looks for the reference first, asks every switch, policy, right and approval at this moment, writes down that it is about to send, sends once, and reads back what
     * is there. An answer that was lost stays unknown until the reference is found or a person decides.
     */
    public function perform(OdooScope $scope, OdooWrite $write): WriteAnswer;
}
