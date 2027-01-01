<?php

namespace App\Enums\Fulfillment;

/** What the owner is told about an account in one word. */
enum HowAnAccountStands: string
{
    /** Nobody gave it anything to do. Every new account begins here. */
    case Unassigned = 'unassigned';
    case AtWork = 'at_work';
    /** It stood before accounts had roles, and goes on by its own settings. */
    case AsBefore = 'as_before';
    case SwitchedOff = 'switched_off';
    case Stopped = 'stopped';
    case ContractOver = 'contract_over';

    public function labelKey(): string
    {
        return 'account_stands_' . $this->value;
    }

    public function tone(): string
    {
        return match ($this) {
            self::AtWork, self::AsBefore => 'success',
            self::Stopped => 'danger',
            self::ContractOver => 'warning',
            self::Unassigned, self::SwitchedOff => 'neutral',
        };
    }

    public function isWorking(): bool
    {
        return in_array($this, [self::AtWork, self::AsBefore], true);
    }
}
