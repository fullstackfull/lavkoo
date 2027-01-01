<?php

namespace App\Services\Payments\Engine\Routing;

use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentWayPlace;
use App\Services\Payments\Engine\Data\ChosenWay;
use Illuminate\Support\Collection;

/** Everything one answer of the choice is read from, read once, so that asking for every way of a checkout costs no more than asking for one. */
final readonly class MarketAsSeen
{
    /**
     * @param list<string> $concerned gateways, in the order they always had
     * @param list<string> $governed
     * @param array<string, string> $stopped
     * @param array{hidden: array<string, mixed>, preferred: array<string, int>} $judged by the routing rules
     * @param Collection<string, Collection<int, PaymentGatewayOffer>> $offers by gateway
     * @param Collection<string, Collection<int, PaymentAccountAssignment>> $assignments by gateway
     */
    public function __construct(
        public int $version,
        public array $concerned,
        public array $governed,
        public array $stopped,
        public array $judged,
        public Collection $offers,
        public Collection $assignments,
        public ?WhatIsKnown $known,
    ) {
    }

    /** @return list<string> gateways that are shown by their ways: an account that is on is divided into them */
    public function divided(): array
    {
        return array_values(array_filter($this->concerned, fn (string $gateway): bool => in_array($gateway, $this->governed, true) && $this->assignments->get($gateway, collect())
            ->contains(fn (PaymentAccountAssignment $one): bool => $one->is_on && $this->known?->waysOf(assignment: $one)->isDivided() === true)));
    }

    /** @param list<string> $gateways @return array<string, ChosenWay> by name, every way any of their accounts carries */
    public function waysOf(array $gateways): array
    {
        $ways = [];
        foreach (collect($gateways)->flatMap(fn (string $gateway): iterable => $this->assignments->get($gateway, []))->where('is_on', true) as $assignment) {
            foreach ($this->known->waysOf(assignment: $assignment)->entries() as $way) {
                $ways[$way->name()] ??= $way;
            }
        }

        return $ways;
    }

    /** @param Collection<int, PaymentWayPlace> $places those of the market last @return array<string, int> */
    public static function placesByName(Collection $places): array
    {
        return $places->mapWithKeys(static fn (PaymentWayPlace $place): array => [ChosenWay::nameOf(kind: $place->kind, programme: $place->programme) => $place->position])->all();
    }
}
