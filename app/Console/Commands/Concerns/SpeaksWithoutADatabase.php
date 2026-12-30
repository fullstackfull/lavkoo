<?php

namespace App\Console\Commands\Concerns;

use Throwable;

/** A command that is needed most when the database is gone: it speaks the language of the shop, and plain English where that language cannot be asked for. */
trait SpeaksWithoutADatabase
{
    /** @param array<string, string|int|null> $with */
    private function word(string $key, array $with = []): string
    {
        try {
            $said = (string) translate($key);
        } catch (Throwable) {
            $said = ucfirst(str_replace('_', ' ', $key));
        }

        return strtr($said, array_map(strval(...), $with));
    }
}
