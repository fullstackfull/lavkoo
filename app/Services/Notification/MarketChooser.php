<?php

namespace App\Services\Notification;

use App\Services\Notification\Contracts\HoldsAMarketsOwnRow;
use Illuminate\Container\Attributes\Singleton;

/**
 * Which market an operator is writing for, answered once for every screen that writes one market's text (I1-03).
 *
 * The push message screen and the e-mail template screen ask the same four questions -- may a market have text of its own here, which
 * markets may THIS employee write, which one did the form name, and did it name one at all -- and the answers have to be the same on both.
 * A second copy of them is a market offered on one screen and refused on the other, or, worse, two different ideas of what "no market"
 * means on a save.
 *
 * The table is passed in rather than known, because the two screens write different tables and the only thing this needs of either is
 * whether the column is there ({@see HoldsAMarketsOwnRow}). The SCOPE rule it does not own at all: that is {@see OperatorMarkets}, which
 * the broadcast screen reads too.
 */
#[Singleton]
final class MarketChooser
{
    public function __construct(private readonly OperatorMarkets $markets)
    {
    }

    /** Whether a market may be given text of its own in this table at all: storefronts are on and the migration has run. */
    public function isAvailable(HoldsAMarketsOwnRow $table): bool
    {
        return (bool) config('gcc.storefronts.enabled', false) && $table->thePlatformsOwnRow() !== [];
    }

    /**
     * The markets this screen offers, empty while the mechanism is unavailable.
     *
     * @return list<string>
     */
    public function choices(HoldsAMarketsOwnRow $table): array
    {
        return $this->isAvailable($table) ? $this->markets->choices() : [];
    }

    /** The market this request is editing, or null for the platform's own text, which is the screen as it has always been. */
    public function chosen(mixed $asked, HoldsAMarketsOwnRow $table): ?string
    {
        return $this->isAvailable($table) ? $this->markets->oneOf($asked) : null;
    }

    /**
     * Whether the form NAMED a market at all, whatever this employee may do with it.
     *
     * {@see chosen()} answers null both for "no market: the platform's own text" and for "a market this employee may not write", which is
     * the right answer on the READ path -- such a request is shown the platform's screen, the screen that employee already has. On the
     * WRITE path the two must not be confused, and the caller asks this to tell them apart: a save that names a market nobody may write
     * has to be REFUSED, because the platform's save and a market's save carry different fields, and the platform's save reading a market
     * form would write emptiness over the text every market falls back to.
     */
    public function namesAMarket(mixed $asked): bool
    {
        return !is_array($asked) && trim((string) $asked) !== '';
    }
}
