<?php

namespace App\Services\Payments\PayPlans\Data;

use App\Services\Payments\Bnpl\Plans\PriceShown;

/**
 * What one market shows of paying later under a price, whole. A gateway that is not written here is shown nowhere, so a shop that published nothing shows nothing.
 *
 * Every condition of a gateway narrows what its contract and the engine allow; none can widen it.
 */
final readonly class PlanSettings
{
    public const PLACES = [PriceShown::PRODUCT, PriceShown::CART];

    public const LISTS = ['categories', 'products', 'sellers'];

    public const OFFERS = ['any', 'only', 'never'];

    public const NOTHING = [
        PriceShown::PRODUCT => false, PriceShown::CART => false, 'min' => null, 'max' => null, 'from' => null, 'until' => null, 'offers' => 'any',
        'only' => ['categories' => [], 'products' => [], 'sellers' => []], 'never' => ['categories' => [], 'products' => [], 'sellers' => []],
    ];

    /**
     * @param list<string> $order gateways, the first is shown first
     * @param array<string, array<string, mixed>> $gateways by key, each whole as {@see NOTHING}
     */
    public function __construct(public array $order = [], public array $gateways = [])
    {
    }

    /** @param array<string, mixed>|null $stored */
    public static function fromArray(?array $stored): self
    {
        $gateways = [];
        foreach ((array) ($stored['gateways'] ?? []) as $gateway => $says) {
            $gateways[(string) $gateway] = self::whole(says: (array) $says);
        }
        ksort($gateways);

        return new self(order: array_values(array_unique(array_map(strval(...), (array) ($stored['order'] ?? [])))), gateways: $gateways);
    }

    /** @return array{order: list<string>, gateways: array<string, array<string, mixed>>} */
    public function toArray(): array
    {
        return ['order' => $this->order, 'gateways' => $this->gateways];
    }

    /** @return array<string, mixed> */
    public function of(string $gateway): array
    {
        return $this->gateways[$gateway] ?? self::NOTHING;
    }

    public function isDecided(string $gateway): bool
    {
        return isset($this->gateways[$gateway]);
    }

    public function shows(string $gateway, string $place): bool
    {
        return $this->of(gateway: $gateway)[$place] === true;
    }

    public function showsAnythingAt(string $place): bool
    {
        return $this->shownAt(place: $place) !== [];
    }

    /** @return list<string> in the order they are shown */
    public function shownAt(string $place): array
    {
        $shown = array_filter(array_keys($this->gateways), fn (string $gateway): bool => $this->shows(gateway: $gateway, place: $place));

        return array_values(array_unique([...array_intersect($this->order, $shown), ...$shown]));
    }

    /** @param array<string, mixed> $says */
    public function with(string $gateway, array $says): self
    {
        return self::fromArray(['order' => $this->order, 'gateways' => [...$this->gateways, $gateway => $says]]);
    }

    /** @param list<string> $order */
    public function ordered(array $order): self
    {
        return self::fromArray(['order' => $order, 'gateways' => $this->gateways]);
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }

    /**
     * @param array<string, mixed> $says
     * @return array<string, mixed>
     */
    private static function whole(array $says): array
    {
        $whole = self::NOTHING;
        foreach (self::PLACES as $place) {
            $whole[$place] = (bool) ($says[$place] ?? false);
        }
        foreach (['min', 'max', 'from', 'until'] as $name) {
            $whole[$name] = blank($says[$name] ?? null) ? null : (string) $says[$name];
        }
        $whole['offers'] = in_array($says['offers'] ?? null, self::OFFERS, true) ? $says['offers'] : 'any';
        foreach (['only', 'never'] as $side) {
            foreach (self::LISTS as $list) {
                $numbers = array_values(array_unique(array_map(intval(...), (array) ($says[$side][$list] ?? []))));
                sort($numbers);
                $whole[$side][$list] = $numbers;
            }
        }

        return $whole;
    }
}
