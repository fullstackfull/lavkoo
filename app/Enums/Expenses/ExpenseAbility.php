<?php

namespace App\Enums\Expenses;

/** Each is given on its own: who may pay is not by that who may approve. */
enum ExpenseAbility: string
{
    case Enter = 'enter';
    case ReadAll = 'read_all';
    case Approve = 'approve';
    case Pay = 'pay';
    case Send = 'send';
    case Post = 'post';
    case Export = 'export';
    case Payroll = 'payroll';
    case Settle = 'settle';

    /** What a holder of the module has before anybody named roles: writing down an expense of their own, and nothing beyond it. */
    public function isGivenWithTheModule(): bool
    {
        return $this === self::Enter;
    }

    public function label(): string
    {
        return translate('expense_ability_' . $this->value);
    }
}
