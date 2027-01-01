<?php

namespace App\Services\Odoo\Data;

use RuntimeException;

/**
 * Thrown by a teller that cannot go on before somebody decides something: an account, a tax, a way of shipping. The event is held, costs no attempt and is told again when
 * `AsksAgain::choiceWasMade()` names the choice, and once a day besides. Later events of the same order wait behind it in its own domain and in no other.
 */
final class WaitsForAChoice extends RuntimeException
{
    /**
     * @param string $choice what it waits for, as the part that keeps the choice names it: `invoicing.journal`; at most 80 characters
     * @param string $reason a stable code for the person who looks at it
     */
    public function __construct(public readonly string $choice, public readonly string $reason)
    {
        parent::__construct("Waits for '{$choice}': {$reason}");
    }
}
