<?php

namespace App\Services\Notification\Contracts;

/**
 * A table whose rows may belong to ONE market, with the platform's own row beside them (I1-03).
 *
 * Two tables are shaped this way -- `notification_messages` and `email_templates` -- and each has a reader of its own, because what is
 * read from them is not alike: one answers a string and the other a whole template. What IS alike is the question every platform reader
 * and every screen has to ask first, "which rows are the platform's", and whether the installation has the column at all. That one answer
 * is this contract, so that {@see \App\Services\Notification\MarketChooser} can serve both screens without knowing either table.
 */
interface HoldsAMarketsOwnRow
{
    /**
     * The filter that narrows a query to the PLATFORM's own rows, and nothing at all before the migration has run.
     *
     * Empty is deliberate and is what keeps an installation that has not run the migration on exactly the queries it runs today: an empty
     * filter array added to a `where()` narrows nothing.
     *
     * @return array<string, null>
     */
    public function thePlatformsOwnRow(): array;
}
