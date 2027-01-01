<?php

namespace App\Services\Fulfillment\Providers\Oto;

use RuntimeException;

/** Something asked for was not done, and nothing was sent. The message is already in the language of whoever asked. */
class OtoRefusal extends RuntimeException
{
    public static function because(string $key, string $detail = ''): self
    {
        return new self(translate($key) . ($detail === '' ? '' : ' (' . $detail . ')'));
    }
}
