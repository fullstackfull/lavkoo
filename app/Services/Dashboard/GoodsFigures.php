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

    /**
     * The panel opens a product by its address, and the phone of a shop by its id.
     *
     * @return list<array{id?: int, name: string, image: string, href?: string, units: int, amount: string, stock: ?int, series: list<float|null>}>
     */
    public function bestProducts(DashboardPeriod $period): array
    {
        $isOfAShop = $period->shop !== null;
        $best = $this->figures->getBestProducts(period: $period, limit: self::PRODUCTS_SHOWN);
        $ids = $best->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $products = Product::query()->whereIn('id', $ids)->get()->keyBy('id');
        $units = $this->figures->getUnitsPerProductAndMoment(period: $period, productIds: $ids)->groupBy('product_id');

        return $best->filter(static fn (object $row): bool => $products->has($row->product_id))
            ->map(static function (object $row) use ($products, $units, $period, $isOfAShop): array {
                $product = $products[$row->product_id];

                return [
                    ...$isOfAShop ? ['id' => (int) $product->id] : [],
                    'name' => (string) ($product->translations->firstWhere('key', 'name')?->value ?? $product->name),
                    'image' => getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product'),
                    ...$isOfAShop ? [] : ['href' => route('admin.products.view', ['addedBy' => $product->added_by === 'seller' ? 'vendor' : 'in-house', 'id' => $product->id])],
                    'units' => (int) $row->units,
                    'amount' => orderMoney(order: $row, amount: $row->amount),
                    'stock' => $product->product_type === 'physical' ? (int) $product->current_stock : null,
                    'series' => $period->line(rows: $units->get($row->product_id, []), column: 'units'),
                ];
            })
            ->values()
            ->all();
    }

    /** @return array{units: int, categories: list<array{name: string, units: int, share: float}>} the units sold by kind; what is not among the first ones is one of its own at the end */
    public function bestCategories(DashboardPeriod $period): array
    {
        $sold = $this->figures->getUnitsPerCategory(period: $period);
        $total = (int) $sold->sum('units');
        $shown = $sold->take(self::CATEGORIES_SHOWN);
        $names = Category::query()->whereIn('id', $shown->pluck('category_id')->filter())->get()->keyBy('id');
        $rest = $total - (int) $shown->sum('units');
        $counted = static fn (string $name, int $units): array => ['name' => $name, 'units' => $units, 'share' => round($units / $total * 100, 1)];

        return [
            'units' => $total,
            'categories' => [
                ...$shown->map(static fn (object $row): array => $counted((string) ($names->get($row->category_id)?->default_name ?? translate('without_a_category')), (int) $row->units))->all(),
                ...$rest > 0 ? [$counted(translate('everything_else'), $rest)] : [],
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
