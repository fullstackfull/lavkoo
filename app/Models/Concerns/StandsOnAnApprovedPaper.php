<?php

namespace App\Models\Concerns;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

/** A row that says who may sell or collect: it counts from its day to its last, once a person approved it and until a person revoked it. */
trait StandsOnAnApprovedPaper
{
    protected function initializeStandsOnAnApprovedPaper(): void
    {
        $this->mergeCasts(['starts_at' => 'datetime', 'ends_at' => 'datetime', 'approved_at' => 'datetime', 'revoked_at' => 'datetime']);
    }

    /** @param Builder<static> $query */
    public function scopeInForceAt(Builder $query, DateTimeInterface $moment): void
    {
        $query->whereNotNull('approved_at')->whereNull('revoked_at')->where('starts_at', '<=', $moment)
            ->where(static fn (Builder $ends): Builder => $ends->whereNull('ends_at')->orWhere('ends_at', '>', $moment));
    }
}
