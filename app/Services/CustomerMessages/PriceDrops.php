<?php

namespace App\Services\CustomerMessages;

use App\Models\CustomerMessage;
use App\Models\Product;
use App\Models\ProductPriceChange;
use App\Models\Wishlist;
use App\Services\Marketing\MarketingConsentGate;
use Illuminate\Support\Collection;

/**
 * Finds what costs less than it did, among what customers wished for.
 *
 * A fall is measured against the lowest price the product was sold at in the 30 days before, out of the recorded history: a price put up for a day to be taken down
 * again is not one, and no earlier price is ever made up.
 */
final class PriceDrops
{
    /** Two prices nearer than this are the same price. */
    public const A_COIN = 0.001;

    private const DAYS_LOOKED_BACK = 30;

    public function __construct(
        private readonly MessageRules $rules,
        private readonly MessageOutbox $outbox,
        private readonly MarketingConsentGate $consent,
    ) {
    }

    /** @return int how many customers will be told */
    public function gather(): int
    {
        if (!$this->consent->enabled() || !$this->outbox->takes(kind: MessageKind::PriceDrop)) {
            return 0;
        }
        $falls = $this->fallsOfTheLastDay();
        $told = 0;

        Wishlist::query()
            ->whereIn('product_id', $falls->keys())
            ->whereNotIn('customer_id', CustomerMessage::query()->where('kind', MessageKind::PriceDrop->value)->where('created_at', '>=', now()->subDay())->whereNotNull('customer_id')->select('customer_id'))
            ->select('customer_id')
            ->distinct()
            ->orderBy('customer_id')
            ->chunk(500, function (Collection $customers) use ($falls, &$told): void {
                $wished = Wishlist::query()->whereIn('customer_id', $customers->pluck('customer_id'))->whereIn('product_id', $falls->keys())->get(['customer_id', 'product_id'])->groupBy('customer_id');
                foreach ($wished as $customerId => $wishes) {
                    $told += (int) $this->tell(customerId: (int) $customerId, falls: $falls->only($wishes->pluck('product_id')->all()));
                }
            });

        return $told;
    }

    public static function sellingPrice(float $price, float $discount, ?string $discountType): float
    {
        return max(0, $price - ($discountType === 'percent' ? $price * $discount / 100 : $discount));
    }

    public static function isThere(Product $product): bool
    {
        return $product->product_type === 'digital' || (int) $product->current_stock > 0;
    }

    /** One message names the largest fall and says how many more there are. */
    private function tell(int $customerId, Collection $falls): bool
    {
        $largest = $falls->sortByDesc('share')->first();

        return $this->outbox->put(
            kind: MessageKind::PriceDrop,
            about: "price:{$largest['change']}",
            customerId: $customerId,
            market: MarketOfTheMessage::ofProduct(productId: $largest['product']),
            productId: $largest['product'],
            facts: ['before' => $largest['before'], 'after' => $largest['after'], 'more' => $falls->count() - 1],
        );
    }

    /** @return Collection<int, array{product: int, change: int, before: float, after: float, share: float}> by the number of the product */
    private function fallsOfTheLastDay(): Collection
    {
        $moved = ProductPriceChange::query()->where('created_at', '>=', now()->subDay())->whereNotNull('previous_price')->distinct()->pluck('product_id');

        return $moved->chunk(500)->flatMap(function (Collection $ids): array {
            $history = ProductPriceChange::query()
                ->whereIn('product_id', $ids)
                ->where('created_at', '>=', now()->subDays(self::DAYS_LOOKED_BACK))
                ->whereNotNull('previous_price')
                ->orderBy('id')
                ->get()
                ->groupBy('product_id');

            return Product::query()->active()->whereIn('id', $ids)->get()
                ->filter(self::isThere(...))
                ->map(fn (Product $product): ?array => $this->fallOf(product: $product, changes: $history->get($product->id, collect())))
                ->filter()
                ->all();
        })->keyBy('product');
    }

    private function fallOf(Product $product, Collection $changes): ?array
    {
        $before = (float) $changes->map(static fn (ProductPriceChange $change): float => self::sellingPrice(
            price: (float) $change->previous_price,
            discount: (float) $change->previous_discount,
            discountType: $change->previous_discount_type,
        ))->min();
        $after = self::sellingPrice(price: (float) $product->unit_price, discount: (float) $product->discount, discountType: $product->discount_type);
        $share = $before > 0 ? ($before - $after) / $before : 0.0;

        return $after > 0 && $share + self::A_COIN / 10 >= $this->rules->priceShare()
            ? ['product' => (int) $product->id, 'change' => (int) $changes->last()->id, 'before' => $before, 'after' => $after, 'share' => $share]
            : null;
    }
}
