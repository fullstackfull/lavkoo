<?php

namespace Tests\Support\Payments;

use App\Services\Payments\Bnpl\Plans\GivesPlansOfAWay;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Engine\Data\ChosenWay;
use Closure;

/** A gateway that carries lenders and says of each what a test wants it to say. */
final class FakePlansOfWays implements GivesPlansOfAWay
{
    /** @var list<array{string, PriceShown}> */
    public array $asked = [];

    /** @param Closure(PriceShown, ChosenWay): (array|ProviderWidget|null) $says */
    public function __construct(private readonly string $gateway, private readonly Closure $says, private readonly bool $asksTheProvider = false)
    {
    }

    public function gateway(): string
    {
        return $this->gateway;
    }

    public function asksTheProvider(): bool
    {
        return $this->asksTheProvider;
    }

    public function ofWay(PriceShown $price, ChosenWay $way): array|ProviderWidget|null
    {
        $this->asked[] = [$way->name(), $price];

        return ($this->says)($price, $way);
    }
}
