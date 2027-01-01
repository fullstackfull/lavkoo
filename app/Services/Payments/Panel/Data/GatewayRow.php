<?php

namespace App\Services\Payments\Panel\Data;

use App\Models\PaymentAccountCheck;
use App\Services\Payments\Engine\Data\GatewayDescription;

/** One gateway in the list, as far as the reader may see it. */
final readonly class GatewayRow
{
    public const RUNNING = 'running';
    public const STOPPED = 'stopped';
    public const OLD_SETTINGS = 'old_settings';
    public const NOT_CONNECTED = 'not_connected';
    public const BY_HAND = 'by_hand';
    public const STATES = [self::RUNNING, self::STOPPED, self::OLD_SETTINGS, self::BY_HAND, self::NOT_CONNECTED];

    /**
     * @param array<int, AccountCard> $accounts
     * @param array<string, ?int> $places the place in each market it serves, null where nobody gave it one
     * @param list<string> $currencies
     * @param array<int, PaymentAccountCheck> $checks by account
     */
    public function __construct(
        public GatewayDescription $gateway,
        public string $name,
        public string $state,
        public array $accounts,
        public array $places,
        public array $currencies,
        public array $checks,
        public GatewayNews $news,
    ) {
    }

    /** The worst of the last looks at its accounts, so one that failed is not hidden behind one that passed. */
    public function lastCheck(): ?PaymentAccountCheck
    {
        return collect($this->checks)->sortBy(static fn (PaymentAccountCheck $check): array => [$check->passed, -$check->updated_at->getTimestamp()])->first();
    }

    public function wasNeverCheckedWhole(): bool
    {
        return count($this->checks) < count($this->accounts);
    }
}
