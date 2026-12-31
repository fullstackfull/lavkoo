<?php

namespace App\Services\Odoo\Contracts;

/** For an OdooWrite that needs an approval and moves money: what the person who approves is shown. The approval itself holds for all the values of the write. */
interface StatesAnAmount
{
    /** A decimal string in `currency()`. */
    public function amount(): string;

    public function currency(): string;
}
