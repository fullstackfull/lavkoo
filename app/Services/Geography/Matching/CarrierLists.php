<?php

namespace App\Services\Geography\Matching;

use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use Illuminate\Container\Attributes\Tag;

/** The carriers that give out a list of places, each by the adapter it registered. */
final class CarrierLists
{
    public const TAG = 'geography.carriers';

    /** @var array<string, ListsPlacesOfACarrier>|null */
    private ?array $byCarrier = null;

    /** @param iterable<ListsPlacesOfACarrier> $adapters */
    public function __construct(#[Tag(self::TAG)] private readonly iterable $adapters)
    {
    }

    public function of(string $carrier): ?ListsPlacesOfACarrier
    {
        return $this->all()[$carrier] ?? null;
    }

    /** @return array<string, ListsPlacesOfACarrier> */
    public function all(): array
    {
        if ($this->byCarrier === null) {
            $this->byCarrier = [];
            foreach ($this->adapters as $adapter) {
                $this->byCarrier[$adapter->carrier()] = $adapter;
            }
        }

        return $this->byCarrier;
    }
}
