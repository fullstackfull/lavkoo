<?php

namespace Tests\Support\Concurrency;

use App\Services\Marketplace\Buying\DraftsForSuppliers;

/** What a worker process does when a person presses "write the drafts". */
final class BuyingOperations
{
    /** @return array{orders: int, left_out: int} */
    public static function draft(array $args): array
    {
        $written = app(DraftsForSuppliers::class)->write(lines: $args['lines'], by: null);

        return ['orders' => $written['orders']->count(), 'left_out' => $written['left_out']];
    }
}
