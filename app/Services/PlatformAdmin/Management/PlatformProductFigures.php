<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\InventoryLocation;
use App\Models\Product;
use App\Models\ProductPriceChange;
use App\Models\StockMovement;
use App\Services\Catalog\TheDiscountAProductFormPosts;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Catalogue\ProductMoneyUnit;
use App\Services\Fulfillment\ProviderStockOwnership;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\PriceChangeRecorder;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\LocationStockReader;
use App\Services\SalesChannels\Inventory\ReservationService;
use App\Services\StockClearanceProductService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What one of the platform's own products costs and how many of it there are, read and changed from the phone (F-048).
 *
 * Both changes are the panel's own: a price is stored as the product form stores it, in the money of the product's market and with its decimals, and is
 * written down by the same recorder; a stock goes through the reasoned adjustment of the inventory ledger. Neither reaches an order that was placed: an
 * order keeps the price it was sold at in its own rows.
 *
 * A change carries what the person saw. What stands is read under a lock, and anything but what they saw is refused with what stands now, so a stale
 * screen cannot undo somebody else's price or an order that took units in between. A repeat of a change that was already made changes nothing.
 */
final class PlatformProductFigures
{
    public const NO_PRICE_OF_ITS_OWN = 'product_is_priced_by_its_files';

    public const DISCOUNT_TAKES_THE_PRICE = 'discount_is_not_below_the_price';

    public const PRICE_IS_ZERO = 'price_is_zero';

    public const NOT_COUNTED = 'product_is_not_counted';

    public const SET_BY_A_WAREHOUSE = 'stock_is_set_by_the_warehouse_sync';

    public const NOT_WRITTEN_DOWN = 'stock_change_could_not_be_written_down';

    public const BELOW_WHAT_IS_HELD = 'stock_is_below_what_is_held';

    public const DISCOUNT_TYPES = ['percent', 'flat'];

    public const PERCENT_DECIMALS = 2;

    public function __construct(
        private readonly PlatformOwnProducts $products,
        private readonly ProductMoneyUnit $money,
        private readonly TheDiscountAProductFormPosts $discounts,
        private readonly InventoryService $inventory,
        private readonly ProviderStockOwnership $ownership,
        private readonly ReservationService $reservations,
        private readonly LocationStockReader $stockReader,
        private readonly InventoryLocationMarket $locationMarket,
        private readonly StockClearanceProductService $clearance,
    ) {
    }

    /** @return array<string, mixed> */
    public function read(PlatformAdminPrincipal $principal, int $productId): array
    {
        return $this->described(product: $this->products->seenBy(principal: $principal, productId: $productId));
    }

    public function decimalsOf(PlatformAdminPrincipal $principal, int $productId): int
    {
        return $this->decimals(product: $this->products->seenBy(principal: $principal, productId: $productId));
    }

    /**
     * @param array{price: string, discount: string, discount_type: string, variants: array<string, string>} $seen
     * @param array{price: string, discount: string, discount_type: string, variants: array<string, string>} $wanted the variants it does not name keep their price
     *
     * @return array{market: string, figures: array<string, mixed>, before: array<string, string|array<string, string>>, after: array<string, string|array<string, string>>}
     */
    public function price(PlatformAdminPrincipal $principal, int $productId, array $seen, array $wanted): array
    {
        $product = $this->products->seenBy(principal: $principal, productId: $productId, forWriting: true);
        $this->refuseUnless(reason: $this->whyThePriceIsNotSetHere(product: $product));

        $stands = $this->priceOf(product: $product);
        $wanted['variants'] = array_replace($stands['variants'], $wanted['variants']);

        if (array_diff_key($wanted['variants'], $stands['variants']) !== []) {
            throw PlatformAdminApiException::invalidField(field: 'variants', expected: 'the variants of the product, each by its own key');
        }

        if (!self::areTheSame($wanted, $stands)) {
            if (!self::areTheSame($seen, $stands)) {
                throw PlatformAdminApiException::changedMeanwhile(what: 'product_price', current: $this->described(product: $product));
            }

            $this->refuseAPriceThePanelRefuses(wanted: $wanted);
            $this->writePrice(product: $product, wanted: $wanted);
        }

        return [
            'market' => $this->products->marketOf(product: $product),
            'figures' => $this->described(product: $product->refresh()),
            'before' => self::written(price: $stands, beside: $wanted),
            'after' => self::written(price: $wanted, beside: $stands),
        ];
    }

    /**
     * @param string|null $variant the variant that was counted, and null for a product that has none
     *
     * @return array{market: string, figures: array<string, mixed>, before: int, after: int}
     */
    public function stock(PlatformAdminPrincipal $principal, int $productId, ?string $variant, int $seen, int $wanted, string $reason, ?string $note): array
    {
        $product = $this->products->seenBy(principal: $principal, productId: $productId, forWriting: true);
        $this->refuseUnless(reason: $this->whyTheStockIsNotSetHere(product: $product));

        $variations = $this->variationsOf(product: $product);
        if (($variations === []) !== ($variant === null) || ($variant !== null && !isset($variations[$variant]))) {
            throw PlatformAdminApiException::invalidField(field: 'variant', expected: $variations === [] ? 'nothing: this product has no variants' : 'the key of one variant of the product');
        }

        $stands = $variant === null ? (int) $product->current_stock : (int) ($variations[$variant]['qty'] ?? 0);

        if ($wanted !== $stands) {
            if ($seen !== $stands) {
                throw PlatformAdminApiException::changedMeanwhile(what: 'product_stock', current: $this->described(product: $product));
            }

            $least = self::leastStock(variant: $variant, variations: $variations, held: $this->heldOf(product: $product, forWriting: true));
            if ($wanted < $least) {
                throw PlatformAdminApiException::notPossible(reason: self::BELOW_WHAT_IS_HELD, extra: ['held' => $least]);
            }

            $done = $this->inventory->adjust(
                productId: $productId,
                delta: $wanted - $stands,
                reason: $reason,
                note: $note,
                by: $principal->adminId(),
                byType: 'admin',
                variant: $variant,
            );
            $this->refuseUnless(reason: match (true) {
                !$done['ok'] => $done['reason'],
                !$done['is_written_down'] => self::NOT_WRITTEN_DOWN,
                default => null,
            });
            DB::afterCommit(static fn () => cacheRemoveByType(type: 'products'));
        }

        return [
            'market' => $this->products->marketOf(product: $product),
            'figures' => $this->described(product: $product->refresh()),
            'before' => $stands,
            'after' => $wanted,
        ];
    }

    /** @return array<string, mixed> */
    private function described(Product $product): array
    {
        $price = $this->priceOf(product: $product);
        $held = $this->heldOf(product: $product);
        $variations = $this->variationsOf(product: $product);

        return [
            'id' => (int) $product->id,
            'name' => (string) $product->getRawOriginal('name'),
            'market' => $this->products->marketOf(product: $product),
            'state' => (int) $product->status === 1 ? 'visible' : 'hidden',
            'currency' => $this->money->forTheApp(product: $product)['currency'] ?? $this->inItsMarket(product: $product, callback: static fn (): string => strtoupper(getCurrencyCode())),
            'decimals' => $this->decimals(product: $product),
            'price' => $price['price'],
            'discount' => $price['discount'],
            'discount_type' => $price['discount_type'],
            'stock' => (int) $product->current_stock,
            'held' => array_sum($held),
            'variants' => array_map(static fn (string $key): array => [
                'key' => $key,
                'price' => $price['variants'][$key],
                'stock' => (int) ($variations[$key]['qty'] ?? 0),
                'held' => $held[$key] ?? 0,
            ], array_map(strval(...), array_keys($variations))),
            'price_is_not_set_here' => $this->whyThePriceIsNotSetHere(product: $product),
            'stock_is_not_set_here' => $this->whyTheStockIsNotSetHere(product: $product),
            'reasons' => StockMovement::REASONS,
        ];
    }

    /** @return array{price: string, discount: string, discount_type: string, variants: array<string, string>} what the product form shows in its boxes */
    private function priceOf(Product $product): array
    {
        $decimals = $this->decimals(product: $product);
        $inABox = fn (mixed $stored): string => number_format((float) $this->money->amountInABox(product: $product, stored: (float) $stored), $decimals, '.', '');
        $type = in_array($product->discount_type, self::DISCOUNT_TYPES, true) ? $product->discount_type : 'flat';

        return [
            'price' => $inABox($product->unit_price),
            'discount' => $type === 'flat' ? $inABox($product->discount) : number_format((float) $product->discount, self::PERCENT_DECIMALS, '.', ''),
            'discount_type' => $type,
            'variants' => array_map(static fn (array $variation): string => $inABox($variation['price'] ?? 0), $this->variationsOf(product: $product)),
        ];
    }

    /** @param array{price: string, discount: string, discount_type: string, variants: array<string, string>} $wanted */
    private function refuseAPriceThePanelRefuses(array $wanted): void
    {
        if ((float) $wanted['price'] <= 0 || array_filter($wanted['variants'], static fn (string $price): bool => (float) $price <= 0) !== []) {
            throw PlatformAdminApiException::notPossible(reason: self::PRICE_IS_ZERO);
        }

        foreach ([$wanted['price'], ...array_values($wanted['variants'])] as $price) {
            if (round((float) $price, 4) <= $this->discounts->amountOff(price: $price, discount: $wanted['discount'], discountType: $wanted['discount_type'])) {
                throw PlatformAdminApiException::notPossible(reason: self::DISCOUNT_TAKES_THE_PRICE);
            }
        }
    }

    /** @param array{price: string, discount: string, discount_type: string, variants: array<string, string>} $wanted */
    private function writePrice(Product $product, array $wanted): void
    {
        $stored = fn (string $amount): float|int => $this->inItsMarket(
            product: $product,
            callback: static fn (): float|int => PostedProductFigures::asStored(converted: currencyConverter(amount: (float) $amount)),
        );
        $variation = json_decode((string) $product->getRawOriginal('variation'), true);

        $product->forceFill([
            'unit_price' => $stored($wanted['price']),
            'discount' => $wanted['discount_type'] === 'flat' ? $stored($wanted['discount']) : (float) $wanted['discount'],
            'discount_type' => $wanted['discount_type'],
        ]);
        if ($wanted['variants'] !== []) {
            $product->variation = json_encode(array_map(static fn (array $entry): array => ['price' => $stored($wanted['variants'][(string) ($entry['type'] ?? '')])] + $entry, $variation));
        }

        PriceChangeRecorder::attributeTo(source: ProductPriceChange::SOURCE_API, reason: null, work: static fn () => $product->save());
        $this->clearance->deactivateWhenTheDiscountNowExceedsTheLowestPrice(product: $product);
        DB::afterCommit(static fn () => cacheRemoveByType(type: 'products'));
    }

    private function whyThePriceIsNotSetHere(Product $product): ?string
    {
        return $product->product_type === 'digital' && $product->digitalVariation()->exists() ? self::NO_PRICE_OF_ITS_OWN : null;
    }

    private function whyTheStockIsNotSetHere(Product $product): ?string
    {
        return match (true) {
            $product->product_type === 'digital' => self::NOT_COUNTED,
            $this->ownership->controllingProvider(productId: $product->id) !== null => self::SET_BY_A_WAREHOUSE,
            default => null,
        };
    }

    /**
     * The units already promised out of the shelf this stock is, which the shop has not taken off it yet.
     *
     * @return array<string, int> by variant, '' for a product without any
     */
    private function heldOf(Product $product, bool $forWriting = false): array
    {
        if (!Schema::hasTable('inventory_reservations') || !Schema::hasTable('inventory_locations')) {
            return [];
        }

        $held = [];
        $shelves = InventoryLocation::query()->where('type', InventoryLocation::TYPE_OWN)->orderBy('id')->get()
            ->filter(fn (InventoryLocation $shelf): bool => $this->locationMarket->holdsProductOf(location: $shelf, productsMarket: $this->products->marketOf(product: $product)));

        foreach ($shelves as $shelf) {
            $isTheShopsStock = $this->stockReader->readsPlatform(location: $shelf);
            // On a shelf that is counted by hand, a figure typed now has the units an order already took off in it.
            $promised = $this->reservations->heldOn(locationId: (int) $shelf->id, productId: (int) $product->id, snapshotAt: now(), untilApplied: $isTheShopsStock, forWriting: $forWriting);
            foreach ($promised as $variant => $units) {
                $held[(string) $variant] = ($held[(string) $variant] ?? 0) + $units;
            }
        }

        return $held;
    }

    /**
     * The least there may be of a variant, or of a product without any, for every unit that is promised to be there. Units promised under a key no variant
     * has any more are of the product all the same: whatever the other variants have to spare covers them, and this one has to cover the rest.
     *
     * @param array<string, array<string, mixed>> $variations
     * @param array<string, int> $held
     */
    private static function leastStock(?string $variant, array $variations, array $held): int
    {
        if ($variant === null) {
            return array_sum($held);
        }

        $ofNoVariant = array_sum(array_diff_key($held, $variations));
        $toSpare = array_sum(array_map(
            static fn (array $other, string|int $key): int => max(0, (int) ($other['qty'] ?? 0) - ($held[$key] ?? 0)),
            $others = array_diff_key($variations, [$variant => true]),
            array_keys($others),
        ));

        return ($held[$variant] ?? 0) + max(0, $ofNoVariant - $toSpare);
    }

    /** @return array<string, array<string, mixed>> each variant by its key */
    private function variationsOf(Product $product): array
    {
        $variations = json_decode((string) $product->getRawOriginal('variation'), true);

        return collect(is_array($variations) ? $variations : [])->filter(static fn (mixed $entry): bool => is_array($entry))
            ->keyBy(static fn (array $entry): string => (string) ($entry['type'] ?? ''))->all();
    }

    private function decimals(Product $product): int
    {
        return productPriceDecimals(product: $product);
    }

    private function inItsMarket(Product $product, Closure $callback): mixed
    {
        return withinTheMarketOfProduct(product: $product, callback: $callback);
    }

    private function refuseUnless(?string $reason): void
    {
        if ($reason !== null) {
            throw PlatformAdminApiException::notPossible(reason: $reason);
        }
    }

    /**
     * @param array<string, mixed> $one
     * @param array<string, mixed> $other
     */
    private static function areTheSame(array $one, array $other): bool
    {
        ksort($one['variants']);
        ksort($other['variants']);

        return $one['price'] === $other['price'] && $one['discount'] === $other['discount'] && $one['discount_type'] === $other['discount_type'] && $one['variants'] === $other['variants'];
    }

    /**
     * A price as its line of the trail says it, with the variants that differ from the other side.
     *
     * @param array{price: string, discount: string, discount_type: string, variants: array<string, string>} $price
     * @param array{variants: array<string, string>} $beside
     *
     * @return array<string, string|array<string, string>>
     */
    private static function written(array $price, array $beside): array
    {
        $changed = array_filter($price['variants'], static fn (string $amount, string|int $key): bool => $amount !== ($beside['variants'][$key] ?? null), ARRAY_FILTER_USE_BOTH);

        return ['price' => $price['price'], 'discount' => $price['discount'], 'discount_type' => $price['discount_type']]
            + ($changed === [] ? [] : ['variants' => $changed]);
    }
}
