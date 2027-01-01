<?php

namespace App\Services\Odoo\Documents\Register;

/** The words a ledger uses for what it writes, each with the kind of event it is. A new word needs a decision before anything is told of it. */
interface NamesLedgerWords
{
    /** @return array<string, array<string, string>> by the ledger, the word, and the code of its kind */
    public function words(): array;
}
