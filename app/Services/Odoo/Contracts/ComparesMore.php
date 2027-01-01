<?php

namespace App\Services\Odoo\Contracts;

/** For an OdooWrite whose `is()` looks at fields it does not fill: a state, a total that Odoo works out. They are read back and never sent. */
interface ComparesMore
{
    /** @return list<string> beside those of `mayFill()` */
    public function alsoCompares(): array;
}
