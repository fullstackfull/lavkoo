<?php

namespace App\Services\Odoo\Engine;

use App\Services\Odoo\Contracts\DeclaresFinancialEvents;
use App\Services\Odoo\Documents\Register\NamesMoneyPlaces;

/** The engine moves no money of its own. It carries what the parts declare. */
class EngineMoney implements DeclaresFinancialEvents, NamesMoneyPlaces
{
    public function kinds(): array
    {
        return [];
    }

    public function recordsBesideTheSource(): array
    {
        return [];
    }

    public function holdNoMovement(): array
    {
        return ['odoo_approvals' => 'What the person who approves a write was shown. The money moves in the document the write makes.'];
    }
}
