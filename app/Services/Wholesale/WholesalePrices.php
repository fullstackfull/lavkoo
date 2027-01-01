<?php

namespace App\Services\Wholesale;

use App\Contracts\Repositories\WholesaleRepositoryInterface;
use App\Models\Cart;
use App\Models\DigitalProductVariation;
use App\Models\Product;
use App\Models\WholesaleGroup;
use App\Models\WholesalePrice;
use App\Services\Payments\PaymentSettlementScope;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Collection;

/**
 * What a member of a group pays for one unit: the one place where the price of a group is worked out.
 *
 * It is told as a larger discount off the same price, because the discount of a line is what the basket, the tax, the commissions, the invoice, the refund and the books
 * all start from. One rule gives it: the lowest of the general percentage, a price for the product, a price for its kind and a price from so many units on, each of the
 * undiscounted price and never one on top of another. Where a discount or a deal everybody gets is as low or lower, it stands and no rule is named.
 */
final class WholesalePrices
{
    private const OF_THE_PLATFORM = 'admin';

    /** @var array<string, Collection<int, WholesalePrice>> */
    private array $prices = [];

    public function __construct(
        private readonly WholesaleBuyer $buyer,
        private readonly WholesaleSettings $settings,
        private readonly WholesaleRepositoryInterface $wholesale,
    ) {
    }

    /**
     * The rule by which whoever buys now gets a unit for less than everybody, or null.
     *
     * @param object|array<string, mixed>|null $product
     */
    public function of(object|array|null $product, float $listPrice, ?string $variant, int $quantity): ?PriceOfAGroup
    {
        $group = $listPrice > 0 && $product !== null ? $this->buyer->group() : null;
        if ($group === null || !$this->isSoldTo(group: $group, product: $product)) {
            return null;
        }

        $best = $this->lowest(group: $group, product: $product, listPrice: $listPrice, variant: (string) $variant, quantity: max(1, $quantity));
        if ($best === null) {
            return null;
        }

        $publicPrice = $listPrice - (float) getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $listPrice, isPublic: true);

        return $best['price'] >= $publicPrice ? null : new PriceOfAGroup(
            groupId: $group->id,
            groupName: $group->name,
            rule: $best['rule'],
            priceId: $best['id'],
            fromQuantity: $best['from'],
            percent: $best['percent'],
            listPrice: $listPrice,
            publicPrice: $publicPrice,
            price: $best['price'],
            takesCoupons: $this->settings->takeCoupons(),
        );
    }

    /** Whether a product in its first kind costs whoever buys now less than everybody. */
    public function isLowered(Product $product, int $units = 1): bool
    {
        return $this->of(product: $product, listPrice: (float) $product->unit_price, variant: null, quantity: $units) !== null;
    }

    /** The rule of a line of a basket; while a payment is settled, the one it had when the payment started. */
    public function ofALine(Cart $line, object|array|null $product = null): ?PriceOfAGroup
    {
        $prices = PaymentSettlementScope::current()?->prices;
        if ($prices?->hasLine(line: (int) $line->id)) {
            return $prices->wholesaleOfLine(line: (int) $line->id);
        }

        return $this->of(product: $product ?? $line->product, listPrice: (float) $line->price, variant: $line->variant, quantity: (int) $line->quantity);
    }

    /** Whether a coupon passes this line by: a line of a basket, or of an order that says of itself what it was sold by. */
    public function isPassedByOfCoupons(mixed $line): bool
    {
        $rule = $line instanceof Cart ? $this->ofALine(line: $line) : null;

        return $rule !== null ? !$rule->takesCoupons : is_array($line) && !empty($line['passed_by_of_coupons']);
    }

    /**
     * What one unit costs whoever buys now from so many units on: only the steps at which the price of the group is lower than everybody's and than buying fewer.
     *
     * @param object|array<string, mixed> $product
     * @return list<array{from: int, price: float}>
     */
    public function steps(object|array $product, float $listPrice, ?string $variant): array
    {
        $group = $this->buyer->group();
        if ($group === null || !$this->isSoldTo(group: $group, product: $product)) {
            return [];
        }

        $steps = [];
        $lowest = INF;
        foreach ($this->pricesFor(group: $group, product: $product)->pluck('from_quantity')->push(1)->unique()->sort() as $from) {
            $price = $this->of(product: $product, listPrice: $listPrice, variant: $variant, quantity: $from)?->price;
            if ($price !== null && $price < $lowest) {
                $steps[] = ['from' => $from, 'price' => $price];
                $lowest = $price;
            }
        }

        return $steps;
    }

    /**
     * The steps of a product and of each of its kinds, for an app that says the price before the basket does.
     *
     * @return list<array{variant: string, from: int, price: float}>
     */
    public function stepsOfEachKind(Product $product): array
    {
        $kinds = collect([['variant' => '', 'price' => $product->unit_price]])
            ->concat(array_map(static fn (array $kind): array => ['variant' => (string) ($kind['type'] ?? ''), 'price' => $kind['price'] ?? 0], json_decode((string) $product->variation, true) ?: []))
            ->concat($product->digitalVariation->map(static fn (DigitalProductVariation $kind): array => ['variant' => (string) $kind->variant_key, 'price' => $kind->price]));

        return $kinds->unique('variant')->flatMap(fn (array $kind): array => array_map(
            static fn (array $step): array => ['variant' => $kind['variant']] + $step,
            $this->steps(product: $product, listPrice: (float) $kind['price'], variant: $kind['variant']),
        ))->values()->all();
    }

    /**
     * The steps as a page writes them: once where every kind costs the same, else for each kind by its name.
     *
     * @return list<array{variant: string, steps: list<array{from: int, price: float}>}>
     */
    public function stepsToShow(Product $product): array
    {
        $kinds = collect($this->stepsOfEachKind(product: $product))->groupBy('variant')
            ->map(static fn (Collection $steps, string|int $variant): array => [
                'variant' => (string) $variant,
                'steps' => $steps->map(static fn (array $step): array => ['from' => $step['from'], 'price' => $step['price']])->values()->all(),
            ]);
        $named = $kinds->reject(static fn (array $kind): bool => $kind['variant'] === '');
        $numberOfKinds = $this->numberOfKinds(product: $product);
        if ($numberOfKinds === 0) {
            return $kinds->values()->all();
        }

        return $named->unique('steps')->count() === 1 && $named->count() === $numberOfKinds
            ? [['variant' => ''] + $named->first()]
            : $named->values()->all();
    }

    private function numberOfKinds(Product $product): int
    {
        return count(json_decode((string) $product->variation, true) ?: []) + $product->digitalVariation->count();
    }

    /** Reads the prices of many products at once, before each of them is asked for. @param list<int> $productIds */
    public function prepare(array $productIds): void
    {
        $group = $this->buyer->group();
        $asked = $group === null ? [] : array_values(array_filter(array_unique($productIds), fn (int $id): bool => !isset($this->prices["$group->id|$id"])));
        if ($asked === []) {
            return;
        }

        $read = $this->wholesale->pricesOf(groupId: $group->id, productIds: $asked)->groupBy('product_id');
        foreach ($asked as $id) {
            $this->prices["$group->id|$id"] = collect($read->get($id, []));
        }
    }

    /**
     * @param object|array<string, mixed> $product
     * @return array{price: float, rule: string, id: int|null, from: int, percent: float|null}|null
     */
    private function lowest(WholesaleGroup $group, object|array $product, float $listPrice, string $variant, int $quantity): ?array
    {
        $offers = $this->pricesFor(group: $group, product: $product)
            ->filter(static fn (WholesalePrice $price): bool => $price->from_quantity <= $quantity && ($price->variant === '' || $price->variant === $variant))
            ->map(static fn (WholesalePrice $price): array => [
                'price' => max(0.0, $price->price),
                'rule' => $price->from_quantity > 1 ? PriceOfAGroup::BY_QUANTITY : PriceOfAGroup::FIXED,
                'id' => $price->id, 'from' => $price->from_quantity, 'percent' => null,
            ]);
        if ($group->percent > 0 && $this->isOfThePlatform($product)) {
            $offers->push([
                'price' => max(0.0, $listPrice - $listPrice * $group->percent / 100),
                'rule' => PriceOfAGroup::PERCENT, 'id' => null, 'from' => 1, 'percent' => $group->percent,
            ]);
        }

        return $offers->sortBy('price')->first();
    }

    /**
     * Prices of the platform for its own goods, and those of a seller for theirs while sellers may set them.
     *
     * @param object|array<string, mixed> $product
     * @return Collection<int, WholesalePrice>
     */
    private function pricesFor(WholesaleGroup $group, object|array $product): Collection
    {
        $isOfThePlatform = $this->isOfThePlatform($product);
        if (!$isOfThePlatform && !$this->settings->sellersMaySetThem()) {
            return collect();
        }

        $productId = (int) ($product['id'] ?? 0);
        $this->prepare(productIds: [$productId]);
        $whose = $isOfThePlatform ? null : (int) ($product['user_id'] ?? 0);

        return $this->prices["$group->id|$productId"]->filter(static fn (WholesalePrice $price): bool => $price->seller_id === $whose);
    }

    /** @param object|array<string, mixed> $product */
    private function isOfThePlatform(object|array $product): bool
    {
        return ($product['added_by'] ?? self::OF_THE_PLATFORM) === self::OF_THE_PLATFORM;
    }

    /** A group buys in one country; the money of its prices is that country's. @param object|array<string, mixed> $product */
    private function isSoldTo(WholesaleGroup $group, object|array $product): bool
    {
        return !ProductCountry::isTracked()
            || ($group->storefront_country ?? ProductCountry::defaultCountry()) === (data_get($product, StorefrontCatalog::COLUMN) ?? ProductCountry::defaultCountry());
    }
}
