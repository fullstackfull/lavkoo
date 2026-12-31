<?php

namespace App\Traits;

use RuntimeException;

/** A row that says what somebody did on a day. It is written once, and neither changed nor removed. */
trait IsWrittenOnce
{
    protected static function bootIsWrittenOnce(): void
    {
        $refuse = static fn (self $row): never => throw new RuntimeException('A row of ' . $row->getTable() . ' is written once: it is neither changed nor removed.');

        static::updating($refuse);
        static::deleting($refuse);
    }
}
