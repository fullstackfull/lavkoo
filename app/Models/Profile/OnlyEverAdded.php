<?php

namespace App\Models\Profile;

use LogicException;

/** A row of a book: a mistake is put right by another row. */
trait OnlyEverAdded
{
    protected static function bootOnlyEverAdded(): void
    {
        self::updating(static fn () => throw new LogicException('A row of the books is never changed: ' . static::class));
        self::deleting(static fn () => throw new LogicException('A row of the books is never deleted: ' . static::class));
    }
}
