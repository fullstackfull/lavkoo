<?php

namespace App\Services\Orders\Reconciliation;

use App\Services\Wallet\Reconciliation\ReconciliationOptions;
use Closure;

/** What the operator asked the order reconciliation to do. */
final readonly class OrderReconciliationOptions
{
    /**
     * @param list<string> $explained ids of orders, or of payments no order carries, whose difference an operator has explained with evidence
     * @param int $listUnexplained how many ids are listed under each kind of unexplained difference (0: none; ids only, never a name)
     * @param Closure(string, string, float): void|null $seesEach is told of every unexplained difference: its kind, its id and how much it is
     */
    public function __construct(public array $explained = [], public int $listUnexplained = 0, public ?Closure $seesEach = null)
    {
    }

    public function listLimit(): int
    {
        return max(0, min(ReconciliationOptions::MAX_LISTED, $this->listUnexplained));
    }
}
