<?php

namespace App\Services\Odoo\Matching\Data;

use App\Enums\Odoo\Matching\ReadState;

final readonly class SideRead
{
    /** @param string|null $until the last day it was read to (Y-m-d), for {@see ReadState::UntilADay} @param string|null $reason a stable code, never the words of a server */
    public function __construct(public string $side, public ReadState $state, public ?string $until = null, public ?string $reason = null)
    {
    }

    /** Whether an event of this day would have been seen if it were there. */
    public function wouldHaveShown(string $day): bool
    {
        return $this->state === ReadState::Whole || ($this->state === ReadState::UntilADay && $this->until !== null && $day <= $this->until);
    }

    public function isCutShort(): bool
    {
        return $this->state === ReadState::NotToTheEnd;
    }
}
