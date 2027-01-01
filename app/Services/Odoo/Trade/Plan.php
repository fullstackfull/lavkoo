<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\InboundResult;
use Closure;

/** What a record of Odoo would do here. The preview reads the result, and only the taking runs the rest: one judgement for both. */
final readonly class Plan
{
    /** @param Closure(): mixed|null $do */
    public function __construct(public InboundResult $result, public ?Closure $do = null)
    {
    }

    public static function nothing(InboundResult $result): self
    {
        return new self(result: $result);
    }
}
