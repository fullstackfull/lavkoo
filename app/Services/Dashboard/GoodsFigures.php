<?php

namespace App\Services\Dashboard;

use App\Contracts\Repositories\SalesFiguresRepositoryInterface;
use App\Models\Category;
use App\Models\Product;
use App\Services\Marketplace\ShopInTheGrant;

/** Which products and which kinds of products a period sold, and how full the shelves are now. */
final class GoodsFigures
{
    private const PRODUCTS_SHOWN = 6;

    private const CATEGORIES_SHOWN = 5;

    public function __construct(private readonly SalesFiguresRepositoryInterface $figures)
    {
    }

    /** @return list<array{id: int, name: string, image: string, href?: string, units: int, amount: string, stock: ?int, series: list<float|null>}> with the page of the panel, which a shop does not open */
    public function bestProducts(DashboardPeriod $period): array
    {
        $isOfThePanel = $period->shop === null;
        $best = $this->figures->getBestProducts(period: $period, limit: self::PRODUCTS_SHOWN);
        $ids = $best->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $products = Product::query()->whereIn('id', $ids)->get()->keyBy('id');
        $units = $this->figures->getUnitsPerProductAndMoment(period: $period, productIds: $ids)->groupBy('product_id');

        return $best->filter(static fn (object $row): bool => $products->has($row->product_id))
            ->map(static function (object $row) use ($products, $units, $period, $isOfThePanel): array {
                $product = $products[$row->product_id];

                return [
                    'id' => (int) $product->id,
                    'name' => (string) ($product->translations->firstWhere('key', 'name')?->value ?? $product->name),
                    'image' => getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product'),
                    ...$isOfThePanel ? ['href' => route('admin.products.view', ['addedBy' => $product->added_by === 'seller' ? 'vendor' : 'in-house', 'id' => $product->id])] : [],
                    'units' => (int) $row->units,
                    'amount' => orderMoney(order: $row, amount: $row->amount),
                    'stock' => $product->product_type === 'physical' ? (int) $product->current_stock : null,
                    'series' => $period->line(rows: $units->get($row->product_id, []), column: 'units'),
                ];
            })
            ->values()
            ->all();
    }

    /** @return array{units: int, categories: list<array{id: ?int, name: string, image: ?string, units: int, share: float}>} the units sold by kind; what is not among the first ones is one of its own at the end */
    public function bestCategories(DashboardPeriod $period): array
    {
        $sold = $this->figures->getUnitsPerCategory(period: $period);
        $total = (int) $sold->sum('units');
        $shown = $sold->take(self::CATEGORIES_SHOWN);
        $categories = Category::query()->whereIn('id', $shown->pluck('category_id')->filter())->get()->keyBy('id');
        $rest = $total - (int) $shown->sum('units');
        $counted = static fn (?Category $category, string $name, int $units): array => [
            'id' => $category?->id,
            'name' => $name,
            'image' => filled($category?->icon) ? getStorageImages(path: $category->icon_full_url, type: 'backend-category') : null,
            'units' => $units,
            'share' => round($units / $total * 100, 1),
        ];
        $counting = static function (object $row) use ($categories, $counted): array {
            $category = $categories->get($row->category_id);

            return $counted($category, (string) ($category?->default_name ?? translate('without_a_category')), (int) $row->units);
        };

        return [
            'units' => $total,
            'categories' => [
                ...$shown->map($counting)->all(),
                ...$rest > 0 ? [$counted(null, translate('everything_else'), $rest)] : [],
            ],
        ];
    }

    /** @return array{plenty: int, low: int, sold_out: int} */
    public function stock(?string $market = null, ?ShopInTheGrant $shop = null): array
    {
        $states = $this->figures->getStockStates(platformLimit: (int) getWebConfig(name: 'stock_limit'), market: $market, shop: $shop);

        return ['plenty' => (int) $states->plenty, 'low' => (int) $states->low, 'sold_out' => (int) $states->sold_out];
    }
}
