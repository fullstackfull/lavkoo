<?php

namespace App\Services\Shipping;

use App\Models\Product;
use App\Services\Storefront\LegalEntityRegistry;
use App\Utils\CartManager;
use DateTimeImmutable;

/**
 * Names the tax an order that crosses a border is really charged (h:189). One rule stands above the rest: the tax named is the tax in the total, read from the setup
 * and the rates the cart itself is taxed with. Which tax a route OUGHT to carry is a legal reading (Q-11) and is never worked out here: an entry of
 * `gcc.shipping.tax.routes` can only confirm what is charged, and one that says something else counts as no entry.
 *
 * Three modes, like the duty's: `off` says nothing at all, `declare` names the tax and says when nobody has confirmed it, `strict` refuses such an order before payment.
 */
final class CrossBorderTax
{
    public const MODE_OFF = 'off';
    public const MODE_DECLARE = 'declare';
    public const MODE_STRICT = 'strict';

    public function __construct(private readonly LegalEntityRegistry $companies)
    {
    }

    /** Anything unrecognised is read as `off`, so a typo never starts refusing orders. */
    public static function mode(): string
    {
        $mode = (string) config('gcc.shipping.tax.mode', self::MODE_OFF);

        return in_array($mode, [self::MODE_DECLARE, self::MODE_STRICT], true) ? $mode : self::MODE_OFF;
    }

    public static function isOn(): bool
    {
        return self::mode() !== self::MODE_OFF;
    }

    /**
     * The tax these goods are charged on this route, or null while the naming is off and for goods that cross no border.
     *
     * @param list<int|string> $productIds
     */
    public function quoteFor(?string $source, ?string $destination, array $productIds): ?OrderTaxQuote
    {
        $from = DestinationCountryCode::of($source);
        $to = DestinationCountryCode::of($destination);
        if (!self::isOn() || $from === null || $to === null || $from === $to || $productIds === []) {
            return null;
        }

        $taxConfig = CartManager::getTaxSystemType();
        $rates = $this->ratesChargedOn(productIds: $productIds, taxConfig: $taxConfig);

        return new OrderTaxQuote(
            country: $from,
            company: $this->companies->forCountry($from)?->legal_name,
            included: (bool) $taxConfig['is_included'],
            rates: $rates,
            confirmed: self::isConfirmed(route: $from . ':' . $to, rates: $rates),
            route: $from . ':' . $to,
        );
    }

    /**
     * Each tax of the goods and of their shipping once, by name and rate.
     *
     * @param list<int|string> $productIds
     * @param array<string, mixed> $taxConfig
     * @return list<array{name: string, rate: float}>
     */
    private function ratesChargedOn(array $productIds, array $taxConfig): array
    {
        $products = Product::query()->whereIn('id', $productIds)->orderBy('id')
            ->with(match ($taxConfig['SystemTaxVatType']) {
                'product_wise' => ['taxVats.tax'],
                'category_wise' => ['category.taxVats.tax'],
                default => [],
            })->get();
        $taxes = $products->flatMap(static fn (Product $product): array => CartManager::taxesOfALine(product: $product, taxConfig: $taxConfig));
        if ($products->contains(static fn (Product $product): bool => $product->product_type !== 'digital')) {
            $taxes = $taxes->concat(CartManager::taxesOfTheShipping(taxConfig: $taxConfig));
        }

        return $taxes->filter()
            ->map(static fn (array $tax): array => ['name' => (string) $tax['name'], 'rate' => (float) $tax['tax_rate']])
            ->unique()->values()->all();
    }

    /**
     * Whether a named reviewer has recorded, for exactly this route, the rates that are charged. There are no wildcards: a reading of the law is made for one
     * country and another.
     *
     * @param list<array{name: string, rate: float}> $rates
     */
    private static function isConfirmed(string $route, array $rates): bool
    {
        $entry = config('gcc.shipping.tax.routes', [])[$route] ?? null;
        if (!is_array($entry) || !is_array($entry['rates'] ?? null) || trim((string) ($entry['reviewed_by'] ?? '')) === '' || !self::isADate($entry['reviewed_on'] ?? null)) {
            return false;
        }
        $confirmed = array_unique(array_map(static fn (mixed $rate): float => (float) $rate, $entry['rates']));
        $charged = array_unique(array_column($rates, 'rate'));
        sort($confirmed);
        sort($charged);

        return $confirmed === $charged;
    }

    private static function isADate(mixed $value): bool
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        return $date !== false && $date->format('Y-m-d') === $value && $date <= new DateTimeImmutable('tomorrow');
    }
}
