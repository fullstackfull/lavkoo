<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\AccountStanding;
use App\Enums\Payments\ExclusionReason;

/** How one account stands in one shop and currency, and the reason behind the word. */
final readonly class AccountInAShop
{
    /**
     * @param bool $isOn the account and the assignment are switched on and in their days; a word says what an account could do and not that it does
     * @param list<int> $clashesWith accounts that would take the same payment
     */
    public function __construct(
        public int $accountId,
        public ?int $assignmentId,
        public ?string $market,
        public ?string $currency,
        public AccountStanding $standing,
        public ?ExclusionReason $reason,
        public bool $isOn,
        public array $clashesWith = [],
    ) {
    }
}
