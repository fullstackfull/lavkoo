<?php

namespace App\Services\Shipping;

use App\Services\Storefront\StorefrontChoice;

/**
 * The tax that is in the total of an order crossing a border (h:189): whose it is, what it is called and at what rate. It states what is charged and nothing about
 * whether that is the right tax for the route: `confirmed` says whether a named reviewer has recorded that for this route.
 */
final readonly class OrderTaxQuote
{
    /** @param list<array{name: string, rate: float}> $rates empty when the order is taxed with nothing */
    public function __construct(
        public string $country,
        public ?string $company,
        public bool $included,
        public array $rates,
        public bool $confirmed,
        public string $route,
    ) {
    }

    /** @param array<string, mixed>|null $kept what an order carries */
    public static function fromArray(?array $kept): ?self
    {
        if (!isset($kept['country'], $kept['route'])) {
            return null;
        }

        return new self(
            country: (string) $kept['country'],
            company: isset($kept['company']) ? (string) $kept['company'] : null,
            included: (bool) ($kept['included'] ?? false),
            rates: array_values(array_map(
                static fn (array $rate): array => ['name' => (string) ($rate['name'] ?? ''), 'rate' => (float) ($rate['rate'] ?? 0)],
                array_filter((array) ($kept['rates'] ?? []), 'is_array'),
            )),
            confirmed: (bool) ($kept['confirmed'] ?? false),
            route: (string) $kept['route'],
        );
    }

    /** The taxes by name and rate, such as `VAT 15%`, or an empty text when nothing is charged. */
    public function ratesInWords(): string
    {
        return implode(' + ', array_map(static fn (array $rate): string => trim($rate['name'] . ' ' . $rate['rate'] . '%'), $this->rates));
    }

    /** The country the goods are sold from, with the company that sells them where one is recorded. */
    public function seller(): string
    {
        return StorefrontChoice::nameOf($this->country) . ($this->company === null ? '' : " ({$this->company})");
    }

    /** How the tax stands to the prices, in the reader's language. */
    public function standing(): string
    {
        return match (true) {
            $this->rates === [] => translate('no_tax_is_charged_on_this_order'),
            $this->included => translate('this_tax_is_included_in_the_prices'),
            default => translate('this_tax_is_added_to_the_prices'),
        };
    }

    /** The sentence shown while nobody has confirmed the tax of this route, in the reader's language, or null. */
    public function notice(): ?string
    {
        return $this->confirmed ? null : translate('the_tax_of_a_delivery_to_this_country_has_not_been_confirmed');
    }

    /** @return array{country: string, company: string|null, included: bool, rates: list<array{name: string, rate: float}>, confirmed: bool, route: string} */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
