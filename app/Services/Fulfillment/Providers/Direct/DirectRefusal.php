<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Services\Fulfillment\Depots\NotDone;

/** Something asked for was not done, and nothing was sent. The message is already in the language of whoever asked. */
class DirectRefusal extends NotDone
{
    public static function because(string $key, string $detail = ''): self
    {
        return new self(translate($key) . ($detail === '' ? '' : ' (' . $detail . ')'));
    }
}
