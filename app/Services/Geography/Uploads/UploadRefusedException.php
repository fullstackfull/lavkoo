<?php

namespace App\Services\Geography\Uploads;

use RuntimeException;

/** Why a file is not taken. The message is a key of the language files. */
final class UploadRefusedException extends RuntimeException
{
    /** @param array<string, int|string> $with */
    public function __construct(string $key, public readonly array $with = [])
    {
        parent::__construct($key);
    }
}
