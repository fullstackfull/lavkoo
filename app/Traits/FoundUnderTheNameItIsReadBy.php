<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

/**
 * A row whose name is kept once and translated beside it is looked for under both: a shopper types the name the page shows, which is the
 * translation wherever there is one.
 */
trait FoundUnderTheNameItIsReadBy
{
    public function scopeNamedLike(Builder $query, string $words): Builder
    {
        $pattern = '%' . $words . '%';

        return $query->where(fn (Builder $named): Builder => $named
            ->where($this->qualifyColumn('name'), 'like', $pattern)
            ->orWhereHas('translations', fn (Builder $translation): Builder => $translation->where('key', 'name')->where('value', 'like', $pattern)));
    }
}
