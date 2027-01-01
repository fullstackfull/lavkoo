<?php

namespace App\Services\Odoo\Documents\Register;

/** What a class that declares financial events may say of them beside their decisions, so that the register shows them whole. */
interface StatesFactsOfEvents
{
    /** @return array<string, EventFacts> by the code of the kind */
    public function facts(): array;
}
