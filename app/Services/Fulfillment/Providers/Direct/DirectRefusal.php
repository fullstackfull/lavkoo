<?php

namespace App\Services\Fulfillment\Providers\Direct;

use RuntimeException;

/** Something asked for was not done, and nothing was sent. The message is already in the language of whoever asked; the key says which reason it is. */
class DirectRefusal extends RuntimeException
{
    public function __construct(string $message, public readonly string $key)
    {
        parent::__construct($message);
    }

    public static function because(string $key, string $detail = ''): self
    {
        return new self(message: translate($key) . ($detail === '' ? '' : ' (' . $detail . ')'), key: $key);
    }
}
