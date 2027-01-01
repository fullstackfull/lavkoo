<?php

namespace App\Enums\Fulfillment;

enum RuleKind: string
{
    /** Names who may ship what it speaks of. */
    case Assign = 'assign';
    /** Keeps companies, or all of them, from what it speaks of. No order of priority passes it. */
    case Ban = 'ban';

    public function labelKey(): string
    {
        return 'rule_kind_' . $this->value;
    }
}
