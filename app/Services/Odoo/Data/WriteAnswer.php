<?php

namespace App\Services\Odoo\Data;

use App\Enums\Odoo\WriteResult;

final readonly class WriteAnswer
{
    /** @param string|null $reason a stable code, never the raw words of the server */
    public function __construct(public WriteResult $result, public ?RemoteRef $ref = null, public ?string $reason = null)
    {
    }

    public function isDone(): bool
    {
        return $this->result === WriteResult::Done || $this->result === WriteResult::FoundThere;
    }
}
