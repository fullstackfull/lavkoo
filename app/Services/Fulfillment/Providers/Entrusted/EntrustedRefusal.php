<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Depots\NotDone;

/** Something asked for was not done, and nothing was sent. The message is already in the language of whoever asked; the key says which reason it is. */
class EntrustedRefusal extends NotDone
{
    public function __construct(string $message, public readonly string $key)
    {
        parent::__construct($message);
    }

    public static function saying(Reason $first, Reason ...$more): self
    {
        return new self(message: implode(' ', array_map(static fn (Reason $reason): string => $reason->text(), [$first, ...$more])), key: $first->key);
    }

    public static function because(string $key, string $detail = ''): self
    {
        return new self(message: translate($key) . ($detail === '' ? '' : ' (' . $detail . ')'), key: $key);
    }
}
