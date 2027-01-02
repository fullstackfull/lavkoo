<?php

namespace App\Services\Geography\Editing;

use RuntimeException;

/** Why a change of a place was not made. The message is a key of the language files. */
final class EditRefusedException extends RuntimeException
{
    /** @param array<string, int|string> $with what the sentence names */
    public function __construct(string $key, public readonly array $with = [])
    {
        parent::__construct($key);
    }
}
