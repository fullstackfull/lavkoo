<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** How many questions a piece of work puts to the database: a page that lists its rows asks as many for two of them as for twenty. */
trait CountsQueries
{
    /** @param callable(): mixed $work */
    private function queriesOf(callable $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $work();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
