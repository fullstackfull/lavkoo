<?php

namespace App\Services\Payments\Bnpl\Plans;

use App\Services\Payments\Engine\Data\ChosenWay;
use InvalidArgumentException;

/**
 * What may be said under a price of one bank or one company that lends, at the account that would take the money. With neither a plan nor a widget there is
 * its name and "see the plans when paying", and no figure.
 */
final readonly class WayShown
{
    /** @param list<ProviderPlan> $plans */
    public function __construct(public string $gateway, public int $accountId, public ChosenWay $way, public array $plans = [], public ?ProviderWidget $widget = null)
    {
        foreach ($plans as $plan) {
            if ($plan->gateway !== $gateway || $plan->accountId !== $accountId || $plan->way === null || self::nameOf($plan->way) !== $this->name()) {
                throw new InvalidArgumentException("A plan of {$plan->gateway} was given for {$this->name()} of {$gateway}, and is not its own.");
            }
        }
    }

    /** `pay_later:valu`, or `bank_instalments` for all banks of an account. */
    public static function nameOf(ChosenWay $way): string
    {
        return blank($way->programme) ? $way->kind->value : "{$way->kind->value}:{$way->programme}";
    }

    public function name(): string
    {
        return self::nameOf($this->way);
    }

    public function isSeenOnlyWhenPaying(): bool
    {
        return $this->plans === [] && $this->widget === null;
    }
}
