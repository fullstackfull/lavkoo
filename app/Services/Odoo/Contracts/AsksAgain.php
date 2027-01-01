<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\OdooScope;

/** Has what was held for a choice told again, now that the choice was made. */
interface AsksAgain
{
    /**
     * @param string $choice as `WaitsForAChoice` named it
     * @return int how many events are told again
     */
    public function choiceWasMade(string $choice, ?OdooScope $scope = null): int;
}
