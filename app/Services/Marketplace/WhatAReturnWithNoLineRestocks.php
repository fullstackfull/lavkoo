<?php

namespace App\Services\Marketplace;

/**
 * How many units a return that names NO order line may put back on the shelf.
 *
 * {@see RestockBudget} caps every other restock at the order line's own quantity, so the shelf can never gain more than left it — that
 * is settled and tested. This is the one case the budget cannot reach: **a return with no `order_details_id` has no line, and the line
 * IS the cap.**
 *
 * The case is reachable BY DESIGN, not by accident. `ReturnLogisticsService::lineThisReturnIsFor()` resolves the line from the order and
 * the product when a caller gives none, and deliberately answers null rather than guess — "two lines of one product in one order are left
 * alone rather than guessed at". So the platform, having refused to say WHICH line came back, then restocked the typed quantity in full:
 * a return typed for 14 units against an order of 13 put 14 on the shelf. One unit of inventory created from nothing, silently, with no
 * record that it was invented.
 *
 * **THE OPTION AS THE OWNER'S REGISTER WORDED IT CANNOT BE BUILT, and saying so is part of this decision.** The register offered "cap at
 * the quantity sold" (`يُسقَف بالكمية المباعة`), and the quantity sold is the LINE's quantity — which is exactly what is missing here.
 * Capping against the order's other lines would invent a cap out of a join nobody specified, and would be a guess of the same kind the
 * resolver refuses to make one function earlier. So the nearest true answer is the one this service already gives when no shelf will take
 * the goods for another reason: **receive them, restock nothing, and report why.**
 *
 *   'as_today'                       the default: the typed quantity goes on the shelf, uncapped and unrecorded as a guess
 *   'nothing_until_a_line_names_it'  the decision: the goods are RECEIVED, nothing is restocked, and `refused` carries the reason, so a
 *                                    person decides where the units go — the same shape as the cross-border refusal (H1-13) beside it
 *
 * **It ships on the default**, under the owner's rule of 2026-12-20 that new behaviour goes behind a switch shipped off and that Saudi
 * behaviour stays as it is. Turning it on REFUSES a restock a Saudi operator gets today, which is the one thing that rule reserves — even
 * though what it refuses is the invention of stock. Nothing else about a return changes under either reading: a return that names its
 * line is capped by the budget exactly as before, on both readings.
 */
final class WhatAReturnWithNoLineRestocks
{
    /** Today: the quantity typed on the return goes back, whatever the order says. */
    public const AS_TODAY = 'as_today';

    /** The decision: nothing goes back until an order line says how much may. */
    public const NOTHING_UNTIL_A_LINE_NAMES_IT = 'nothing_until_a_line_names_it';

    /** What a receipt reports when it put nothing back for want of a line. Read by an operator, so it names the missing thing. */
    public const NO_LINE_NAMES_THE_UNITS = 'no_order_line_names_the_units_this_return_would_put_back';

    /** The reading in force. An unrecognised value is the default, so a typo never silently refuses a restock. */
    public function reading(): string
    {
        $configured = config('gcc.refunds.what_a_return_with_no_line_restocks');

        return $configured === self::NOTHING_UNTIL_A_LINE_NAMES_IT
            ? self::NOTHING_UNTIL_A_LINE_NAMES_IT
            : self::AS_TODAY;
    }

    /** Whether a return with no order line is to put nothing back. */
    public function restocksNothing(): bool
    {
        return $this->reading() === self::NOTHING_UNTIL_A_LINE_NAMES_IT;
    }
}
