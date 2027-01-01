<?php

namespace App\Services\Payments\Doors;

/** What a page or an app needs to ask for the customer's e-mail address. Somebody whose address is on record sees it and is asked for nothing. */
final readonly class EmailAsked
{
    /** @param list<string> $gateways the ones that need it, where not every way does */
    public function __construct(public bool $forEveryWay, public array $gateways, public ?string $known)
    {
    }

    /** @return array{for_every_way: bool, gateways: list<string>, known: ?string} */
    public function toTheApp(): array
    {
        return ['for_every_way' => $this->forEveryWay, 'gateways' => $this->gateways, 'known' => $this->known];
    }
}
