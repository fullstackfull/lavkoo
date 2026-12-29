<?php

namespace App\Services\Catalog;

use App\Contracts\Repositories\SalesFiguresRepositoryInterface;
use App\Models\Product;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Reports\ReportWindow;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** What is read of a product beside its list. Nothing here writes, and what the product cost the shop is not among it. */
final class ProductAtAGlance
{
    private const DAYS_SHOWN = 30;

    public function __construct(private readonly SalesFiguresRepositoryInterface $figures)
    {
    }

    /** @return array<int|string, mixed> what {@see self::of()} reads of the product, loaded with it */
    public static function relations(): array
    {
        return ['brand', 'category', 'seller.shop', 'rating', 'digitalVariation', 'clearanceSale' => static fn (Builder|BelongsTo|HasOne $sale) => $sale->active()];
    }

    /** @return array{product: Product, variants: list<array{name: string, written: string, stock: ?int}>, sold: int, days: list<float|null>, recently: int} */
    public function of(Product $product): array
    {
        $days = $this->unitsPerDay(product: $product);

        return [
            'product' => $product,
            'variants' => self::variantsOf(product: $product),
            'sold' => (int) $product->orderDelivered()->sum('qty'),
            'days' => $days,
            'recently' => (int) array_sum($days),
        ];
    }

    /** @return list<array{name: string, written: string, stock: ?int}> */
    private static function variantsOf(Product $product): array
    {
        $physical = json_decode((string) $product->variation, true) ?: [];

        return [
            ...array_map(static fn (array $variant): array => [
                'name' => (string) ($variant['type'] ?? $variant['sku'] ?? ''),
                'written' => productMoney(product: $product, amount: $variant['price'] ?? 0),
                'stock' => (int) ($variant['qty'] ?? 0),
            ], array_values($physical)),
            ...$product->digitalVariation->map(static fn (object $variant): array => [
                'name' => (string) $variant->variant_key,
                'written' => productMoney(product: $product, amount: $variant->price),
                'stock' => null,
            ])->all(),
        ];
    }

    /** @return list<float|null> the units delivered of the orders of each of the last thirty days, the oldest first */
    private function unitsPerDay(Product $product): array
    {
        $period = new DashboardPeriod(
            type: ReportWindow::CUSTOM,
            window: ReportWindow::make(type: ReportWindow::CUSTOM, from: Carbon::today()->subDays(self::DAYS_SHOWN - 1)->toDateString(), to: Carbon::today()->toDateString()),
        );
        $places = $period->places();

        foreach ($this->figures->getUnitsPerProductAndMoment(period: $period, productIds: [$product->id]) as $sold) {
            $places[(string) $sold->moment] = (float) $sold->units;
        }

        return array_values($places);
    }
}
