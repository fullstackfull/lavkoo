<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Services\Fulfillment\ProviderStockOwnership;
use Illuminate\Support\Facades\DB;

/**
 * A stock typed over the one that stands, on the quantity screens and on the product forms.
 *
 * A typed figure may go up freely and stay as it is; it may not go below the units orders were already promised. The movement of the shelf is written down by
 * {@see \App\Observers\ProductStockObserver} as the row is saved.
 */
final class ShelfCountedByHand
{
    public const BELOW_WHAT_IS_HELD = 'stock_is_below_what_is_held';

    public const SET_BY_A_WAREHOUSE = 'stock_is_set_by_the_warehouse_sync';

    public function __construct(private readonly UnitsPromisedToOrders $promises, private readonly ProviderStockOwnership $ownership)
    {
    }

    /** @return string|null why the count was not written, and null once it is */
    public function set(int $productId, int $units, array|string|null $variation): ?string
    {
        return DB::transaction(function () use ($productId, $units, $variation): ?string {
            $product = Product::where('id', $productId)->lockForUpdate()->firstOrFail();
            if ($this->ownership->controllingProvider(productId: $productId) !== null) {
                return self::SET_BY_A_WAREHOUSE;
            }

            $counted = is_string($variation) ? json_decode($variation, true) : $variation;
            $refusal = $this->refusalOf(product: $product, units: $units, byVariant: array_column(is_array($counted) ? $counted : [], 'qty', 'type'), forWriting: true);
            if ($refusal !== null) {
                return $refusal;
            }

            $product->update(['current_stock' => $units] + ($variation === null ? [] : ['variation' => is_string($variation) ? $variation : json_encode($variation)]));
            DB::afterCommit(static fn () => cacheRemoveByType(type: 'products'));

            return null;
        });
    }

    /** Why the counts of a posted product form cannot stand. The form names a variant's count `qty_` and the variant, a dot written as an underscore. */
    public function refusalOfTheForm(Product $product, object $form): ?string
    {
        if ($product->product_type !== 'physical' || $form['product_type'] !== 'physical' || $this->ownership->controllingProvider(productId: $product->id) !== null) {
            return null;
        }

        // What is no figure is refused by the rules of the form itself, which are asked beside this.
        $counts = array_map(intval(...), array_filter($form->all(), static fn (string|int $field): bool => str_starts_with((string) $field, 'qty_'), ARRAY_FILTER_USE_KEY));
        $byVariant = array_map(
            static fn (array $standing): int => ($counts['qty_' . str_replace('.', '_', (string) ($standing['type'] ?? ''))] ?? 0),
            $this->variantsOf(product: $product),
        );

        return $this->refusalOf(product: $product, units: $counts === [] ? (int) $form['current_stock'] : array_sum($counts), byVariant: $byVariant);
    }

    /** What a refusal of this writer says to whoever counted. */
    public static function inWords(string $refusal): string
    {
        return match ($refusal) {
            self::BELOW_WHAT_IS_HELD => translate('stock_is_below_what_is_held'),
            self::SET_BY_A_WAREHOUSE => translate('stock_is_set_by_the_warehouse_sync'),
        };
    }

    /** @param array<string, int|string> $byVariant */
    private function refusalOf(Product $product, int $units, array $byVariant, bool $forWriting = false): ?string
    {
        $standing = $this->variantsOf(product: $product);
        $held = $this->promises->of(product: $product, forWriting: $forWriting);
        $goesBelow = static fn (int $wanted, int $stands, int $promised): bool => $wanted < $stands && $wanted < $promised;

        $isBelow = $goesBelow($units, (int) $product->current_stock, array_sum($held))
            || array_filter(
                array_intersect_key($held, $standing),
                static fn (int $promised, string|int $variant): bool => $goesBelow((int) ($byVariant[$variant] ?? 0), (int) ($standing[$variant]['qty'] ?? 0), $promised),
                ARRAY_FILTER_USE_BOTH,
            ) !== [];

        return $isBelow ? self::BELOW_WHAT_IS_HELD : null;
    }

    /** @return array<string, array<string, mixed>> */
    private function variantsOf(Product $product): array
    {
        $variations = json_decode((string) $product->getRawOriginal('variation'), true);

        return array_column(array_filter(is_array($variations) ? $variations : [], is_array(...)), null, 'type');
    }
}
