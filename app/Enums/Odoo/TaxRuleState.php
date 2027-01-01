<?php

namespace App\Enums\Odoo;

enum TaxRuleState: string
{
    case Documented = 'documented';
    case Proposed = 'proposed';
    /** The tax does not exist there or does not reach this company, and the reason is written. */
    case DoesNotApply = 'does_not_apply';

    public function decides(): bool
    {
        return $this !== self::Proposed;
    }
}
