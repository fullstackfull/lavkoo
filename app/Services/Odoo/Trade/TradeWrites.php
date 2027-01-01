<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Contracts\DeclaresOdooWrites;
use App\Services\Odoo\Data\OdooOperation;

/** Every write of the trade, from the list its steps are made by. None of them posts, pays, ships or deletes. */
final class TradeWrites implements DeclaresOdooWrites
{
    public function operations(): array
    {
        $operations = [];
        foreach (TradeFields::WRITES as $name => [$model, $method]) {
            $operations[] = new OdooOperation(name: $name, domain: OdooDomain::from(strstr($name, '.', true)), model: $model, method: $method);
        }

        return $operations;
    }
}
