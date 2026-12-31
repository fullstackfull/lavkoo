<?php

namespace App\Services\Odoo\Documents\Register;

/** What a class that declares financial events may say of the tables of its part that hold an amount and are the source of none of its kinds. */
interface NamesMoneyPlaces
{
    /** @return array<string, list<string>> a table that is a second record of a kind, by the codes of those kinds */
    public function recordsBesideTheSource(): array;

    /** @return array<string, string> a table whose amounts move nothing, by the reason */
    public function holdNoMovement(): array;
}
