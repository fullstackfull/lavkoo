<?php

namespace App\Services\SalesChannels\Attention;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * For a source whose rows are not told by their state alone: which of them wait for a person, and what that person needs to see.
 *
 * The list and the action read the rows through the same rule ({@see AttentionSource::rowsForAPerson()}), so nothing can be acted on that is
 * not on the screen.
 */
interface AttentionRule
{
    /** Whether the source stands in the list at all. One that ships behind a setting is not on the screen while the setting is off. */
    public function isInForce(): bool;

    /**
     * @param Builder<Model> $rows
     * @return Builder<Model>
     */
    public function narrow(Builder $rows): Builder;

    /**
     * What a person needs in order to decide about this row, by the code of its label. A fact nobody recorded is null. `market` is the market
     * the row concerns, and the audit line of an action is filed under it.
     *
     * @return array<string, string|CarbonInterface|null>
     */
    public function factsOf(Model $row): array;
}
