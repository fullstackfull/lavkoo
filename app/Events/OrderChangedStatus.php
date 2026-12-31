<?php

namespace App\Events;

use Illuminate\Support\Facades\DB;

/**
 * An order stands in another status than before, whoever moved it and through whichever door.
 *
 * Raised by the writers that change the row without its model; a model that is saved tells its own observers. Whoever has to know of a status listens here and to the
 * model, and not at the screens.
 */
final readonly class OrderChangedStatus
{
    /** @param string|null $previous what it stood in, where the writer knew */
    public function __construct(public int $orderId, public string $status, public ?string $previous = null)
    {
    }

    /** Told once the change is really there: a move that is rolled back never happened. */
    public static function tell(int|string $orderId, string $status, ?string $previous = null): void
    {
        DB::afterCommit(static fn () => event(new self(orderId: (int) $orderId, status: $status, previous: $previous)));
    }
}
