<?php

namespace App\Services\DirectSupply;

use App\Models\DirectSupplyClosedBook;
use App\Services\AuditLogger;
use App\Services\DirectSupply\Support\SupplyRefusal;
use Carbon\CarbonImmutable;

/** Until which day the books of a company are closed. What is found out later about those days is written into the days that are open, and the closed ones stay as they were. */
class ClosedBooks
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function until(?int $companyId): ?CarbonImmutable
    {
        $closed = DirectSupplyClosedBook::query()->where('legal_entity_id', (int) $companyId)->orderByDesc('id')->value('closed_until');

        return $closed === null ? null : CarbonImmutable::parse($closed);
    }

    /** Closing goes forward only: what was closed is not opened again from here. */
    public function close(?int $companyId, string $until, ?int $adminId): DirectSupplyClosedBook
    {
        $day = CarbonImmutable::parse($until)->startOfDay();
        $before = $this->until($companyId);
        if ($day->isFuture() || ($before !== null && $day->lt($before))) {
            throw new SupplyRefusal('books_close_forward');
        }
        $closed = DirectSupplyClosedBook::create(['legal_entity_id' => (int) $companyId, 'closed_until' => $day->toDateString(), 'created_by' => $adminId]);
        $this->audit->record(action: 'direct_supply.books_closed', subject: $closed, before: ['closed_until' => $before?->toDateString()], after: ['closed_until' => $day->toDateString()], context: ['legal_entity_id' => $companyId]);

        return $closed;
    }
}
