<?php

namespace App\Enums\Fulfillment;

/** How something that was asked of a shipping company stands. `Unknown` is not a failure: it may have been done, and it is never asked again blindly. */
enum StateOfAnAsk: string
{
    case Ours = 'ours';
    case Sent = 'sent';
    case Done = 'done';
    case Refused = 'refused';
    case Unknown = 'unknown';

    public function isOpen(): bool
    {
        return in_array($this, [self::Sent, self::Unknown], true);
    }

    public function labelKey(): string
    {
        return 'ask_state_' . $this->value;
    }
}
