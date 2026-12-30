<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Services\Fulfillment\ProviderStockOwnership;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A stock typed over the one that stands, on the quantity screens and on the product forms.
 *
 * A typed figure may go up freely and stay as it is; it may not go below the units orders were already promised. The movement of the shelf is written down by
 * {@see \App\Observers\ProductStockObserver} as the row is saved.
 *
 * A product form carries the shelf it was opened with ({@see ShelfAsTheFormOpened}): a count nobody typed over keeps what stands now, whatever was sold meanwhile,
 * and a typed one is taken only over the count its writer saw.
 */
final class ShelfCountedByHand
{
    public const BELOW_WHAT_IS_HELD = 'stock_is_below_what_is_held';

    public const MOVED_MEANWHILE = 'the_stock_changed_while_the_page_was_open';

    public const SET_BY_A_WAREHOUSE = 'stock_is_set_by_the_warehouse_sync';

    public function __construct(private readonly UnitsPromisedToOrders $promises, private readonly ProviderStockOwnership $ownership)
    {
    }

    /**
     * @param array<string, int>|null $opened the shelf the counter saw, where the screen says it
     *
     * @return string|null why the count was not written, and null once it is
     */
    public function set(int $productId, int $units, array|string|null $variation, ?array $opened = null): ?string
    {
        return DB::transaction(function () use ($productId, $units, $variation, $opened): ?string {
            $product = Product::where('id', $productId)->lockForUpdate()->firstOrFail();
            if ($this->ownership->controllingProvider(productId: $productId) !== null) {
                return self::SET_BY_A_WAREHOUSE;
            }

            $counted = is_string($variation) ? json_decode($variation, true) : $variation;
            $byVariant = array_column(is_array($counted) ? $counted : [], 'qty', 'type');
            $isMoved = $opened !== null && $opened != ShelfAsTheFormOpened::countsOf(product: $product);
            if ($isMoved && ($units !== (int) $product->current_stock || $byVariant !== [])) {
                return self::MOVED_MEANWHILE;
            }
            $refusal = $this->refusalOf(product: $product, units: $units, byVariant: $byVariant, forWriting: true);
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
        $opened = ShelfAsTheFormOpened::postedWith(form: $form, product: $product);
        $standing = array_map(static fn (array $variant): int => (int) ($variant['qty'] ?? 0), $this->variantsOf(product: $product));
        $byVariant = [];
        foreach (array_keys($standing) as $variant) {
            $byVariant[$variant] = $counts['qty_' . str_replace('.', '_', (string) $variant)] ?? 0;
        }

        $posted = $counts === [] ? ['' => (int) $form['current_stock']] : $byVariant;
        ['counts' => $kept, 'moved' => $moved] = self::whatStaysOf(posted: $posted, opened: $opened, standing: $counts === [] ? ['' => (int) $product->current_stock] : $standing);
        if ($moved !== []) {
            return self::MOVED_MEANWHILE;
        }

        // The kinds the form adds are in its sum and not among those that stand.
        $units = $counts === [] ? $kept[''] : array_sum($counts) - array_sum($posted) + array_sum($kept);

        return $this->refusalOf(product: $product, units: $units, byVariant: $counts === [] ? $byVariant : $kept);
    }

    /**
     * Save a product form with the shelf that is true at that moment: the row is locked, and what the form says of the stock is written only where a person changed it.
     *
     * @param array<string, mixed> $update the columns the form writes
     * @param Closure(array<string, mixed>): mixed $write
     *
     * @return array<string, int> the counts that were typed over a figure that had moved meanwhile and were therefore not taken, with what stands ('' for a product without variants)
     */
    public function saveTheForm(int|string $productId, array $update, object $form, Closure $write): array
    {
        return DB::transaction(function () use ($productId, $update, $form, $write): array {
            $product = Product::withoutGlobalScopes()->where('id', $productId)->lockForUpdate()->first();
            $isShelf = $product?->product_type === 'physical' && ($update['product_type'] ?? 'physical') === 'physical' && array_key_exists('current_stock', $update);
            if (!$isShelf) {
                $write($update);

                return [];
            }

            $variations = array_values(array_filter((array) json_decode((string) ($update['variation'] ?? ''), true), is_array(...)));
            $posted = $variations === [] ? ['' => (int) $update['current_stock']] : array_map(intval(...), array_column($variations, 'qty', 'type'));
            $standing = $variations === [] ? ['' => (int) $product->current_stock] : array_map(static fn (array $variant): int => (int) ($variant['qty'] ?? 0), $this->variantsOf(product: $product));
            ['counts' => $counts, 'moved' => $moved] = self::whatStaysOf(posted: $posted, opened: ShelfAsTheFormOpened::postedWith(form: $form, product: $product), standing: $standing);

            foreach ($variations as $place => $variation) {
                if ($counts[$variation['type']] !== $posted[$variation['type']]) {
                    $variations[$place]['qty'] = $counts[$variation['type']];
                }
            }
            // No count of the kinds changed, so the total is not anybody's to change either.
            $update['current_stock'] = $variations !== [] && $counts == $standing ? (int) $product->current_stock : array_sum($counts);
            if ($variations !== []) {
                $update['variation'] = json_encode($variations);
            }

            $write($update);

            return $moved;
        });
    }

    /**
     * @param array<string, int> $posted
     * @param array<string, int>|null $opened null when nothing says what the writer saw: the count is then taken as it was typed
     * @param array<string, int> $standing
     *
     * @return array{counts: array<string, int>, moved: array<string, int>}
     */
    private static function whatStaysOf(array $posted, ?array $opened, array $standing): array
    {
        $moved = [];
        foreach ($posted as $kind => $count) {
            $seen = $opened[$kind] ?? null;
            $stands = $standing[$kind] ?? null;
            if ($seen === null || $stands === null || $seen === $stands || $count === $stands) {
                continue;
            }

            $posted[$kind] = $stands;
            if ($count !== $seen) {
                $moved[$kind] = $stands;
            }
        }

        return ['counts' => $posted, 'moved' => $moved];
    }

    /** What a refusal of this writer says to whoever counted. */
    public static function inWords(string $refusal): string
    {
        return match ($refusal) {
            self::BELOW_WHAT_IS_HELD => translate('stock_is_below_what_is_held'),
            self::MOVED_MEANWHILE => translate('the_stock_changed_while_the_page_was_open'),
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
