<?php

namespace App\Services\Payments\Settlements\Contracts;

use App\Services\Payments\Settlements\Data\ProviderLine;
use App\Services\Payments\Settlements\Data\ProviderTransfer;

/**
 * The statements, transfers and bank lines the general import keeps. This part reads them here and stores none of its own: one import, one store of lines,
 * one screen of the bank (docs/odoo/PROGRAM.md, "Channels").
 */
interface ProviderStatements
{
    /** @return list<string> the statements of a source that count, the oldest first */
    public function of(int $source): array;

    /** @return list<ProviderLine> every line that counts, and none of a statement that was taken back */
    public function lines(string $statement): array;

    /** @return list<ProviderTransfer> those that were announced for it and did not fail, the oldest first */
    public function transfers(string $statement): array;
}
