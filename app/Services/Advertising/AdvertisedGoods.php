<?php

namespace App\Services\Advertising;

use App\Models\Product;
use Illuminate\Container\Attributes\Scoped;

/**
 * What may be named to a house that sells adverts, and what may not: a medicine is refused by them, and that somebody looked at one is nobody's business.
 *
 * Nobody can read out of a shop which of its goods are medicines, so the owner says it once. Until they have, nothing is named, and neither is a product that
 * stands in no category: that it could not be told is not a yes.
 */
#[Scoped]
final class AdvertisedGoods
{
    public const SETTING = 'goods_kept_out_of_adverts';

    /** @var array{categories: list<int>, products: list<int>}|null|false */
    private array|null|false $kept = false;

    public function isSettled(): bool
    {
        return $this->kept() !== null;
    }

    /** @return list<int> */
    public function categories(): array
    {
        return $this->kept()['categories'] ?? [];
    }

    /** @return list<int> */
    public function products(): array
    {
        return $this->kept()['products'] ?? [];
    }

    public function may(Product $product): bool
    {
        $standsIn = $this->categoriesOf(product: $product);

        return $this->isSettled()
            && $standsIn !== []
            && !in_array((int) $product->id, $this->products(), true)
            && array_intersect($standsIn, $this->categories()) === [];
    }

    /**
     * @param list<int> $ids
     * @return list<int> those of them that may be named
     */
    public function among(array $ids): array
    {
        if ($ids === [] || !$this->isSettled()) {
            return [];
        }

        return Product::query()->withoutGlobalScopes()->whereIn('id', $ids)
            ->get(['id', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'category_ids'])
            ->filter($this->may(...))->pluck('id')->map(intval(...))->values()->all();
    }

    /** @return list<int> */
    private function categoriesOf(Product $product): array
    {
        $named = json_decode((string) $product->getRawOriginal('category_ids'), true);

        return array_values(array_unique(array_filter(array_map(intval(...), [
            $product->category_id, $product->sub_category_id, $product->sub_sub_category_id, ...(is_array($named) ? array_column($named, 'id') : []),
        ]))));
    }

    /** @return array{categories: list<int>, products: list<int>}|null */
    private function kept(): ?array
    {
        if ($this->kept === false) {
            $stored = getWebConfig(name: self::SETTING);
            $this->kept = is_array($stored)
                ? ['categories' => array_map(intval(...), array_values($stored['categories'] ?? [])), 'products' => array_map(intval(...), array_values($stored['products'] ?? []))]
                : null;
        }

        return $this->kept;
    }
}
