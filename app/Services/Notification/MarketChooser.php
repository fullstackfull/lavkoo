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

    /**
     * Whether this table can hold one market's own text at all, which is true once its migration has added the column.
     *
     * It does NOT read the storefront switch, although both callers below are closed while that switch is off. The switch is
     * {@see OperatorMarkets}' to read: it answers no markets at all while storefronts are off, so a second read here would be a second
     * place to keep a rule in step with -- and one no test could tell apart from the first, which is exactly how such a copy goes wrong.
     */
    private function marketsMayHaveTheirOwn(HoldsAMarketsOwnRow $table): bool
    {
        return $table->thePlatformsOwnRow() !== [];
    }

    /**
     * The markets this screen offers, empty while the mechanism is unavailable.
     *
     * @return list<string>
     */
    public function choices(HoldsAMarketsOwnRow $table): array
    {
        return $this->marketsMayHaveTheirOwn($table) ? $this->markets->choices() : [];
    }

    /** The market this request is editing, or null for the platform's own text, which is the screen as it has always been. */
    public function chosen(mixed $asked, HoldsAMarketsOwnRow $table): ?string
    {
        return $this->marketsMayHaveTheirOwn($table) ? $this->markets->oneOf($asked) : null;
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
