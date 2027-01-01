<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Services\Fulfillment\Decision\Data\LineAsked;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Storefront\StorefrontCatalog;

/** One line of a basket or of an order with the row of its product, the same for both, so that both are split into the same parcels. */
final readonly class GoodsLine
{
    /**
     * @param string $group what is ordered together: the group of a basket, or the order
     * @param int $sellerId 0 is the shop itself
     * @param string|null $holder the company in whose store the product stands, as the product or the order line says it
     * @param int|null $accountId the account the order line was placed under
     * @param float $stored what the customer pays for the line, as the platform stores money
     * @param list<int>|null $sizeMillimetres length, width and height of one piece
     * @param list<string>|null $goodsKinds
     */
    public function __construct(
        public int $id,
        public string $group,
        public object $product,
        public int $quantity,
        public int $sellerId,
        public ?string $holder,
        public ?int $accountId,
        public bool $isPlaced,
        public float $stored,
        public string $variant = '',
        public ?array $sizeMillimetres = null,
        public ?array $goodsKinds = null,
    ) {
    }

    /** @param list<int>|null $sizeMillimetres @param list<string>|null $goodsKinds */
    public function knowing(?array $sizeMillimetres, ?array $goodsKinds): self
    {
        return new self(...['sizeMillimetres' => $sizeMillimetres, 'goodsKinds' => $goodsKinds] + get_object_vars($this));
    }

    /** These many of its units. */
    public function only(int $units): self
    {
        return new self(...['quantity' => $units, 'stored' => $this->stored * $units / max(1, $this->quantity)] + get_object_vars($this));
    }

    public function productId(): int
    {
        return (int) $this->product->id;
    }

    public function market(): ?string
    {
        return trim((string) ($this->product->{StorefrontCatalog::COLUMN} ?? '')) ?: null;
    }

    public function legalEntityId(): ?int
    {
        $number = $this->product->{StorefrontCatalog::ENTITY_COLUMN} ?? null;

        return is_numeric($number) ? (int) $number : null;
    }

    public function asked(PlaceOfGoods $place, ProviderCurrency $currency): LineAsked
    {
        $value = $currency->fromStored($this->stored);

        return new LineAsked(
            productId: $this->productId(), quantity: $this->quantity, sku: $this->sku(), brandId: is_numeric($this->product->brand_id ?? null) ? (int) $this->product->brand_id : null,
            categoryIds: $this->categoryIds(), weightGrams: $this->weightGrams(),
            sizeMillimetres: $this->sizeMillimetres, goodsKinds: $this->goodsKinds,
            value: $value === null ? null : (string) $value, stockKind: $place->stockKind($this->sellerId),
            suppliedFrom: $place->isSuppliedByHolder ? $place->from : null, orderLineId: $this->isPlaced ? $this->id : null,
        );
    }

    /** Of one piece; null where nobody wrote it down. */
    public function weightGrams(): ?int
    {
        return (int) ($this->product->weight_grams ?? 0) > 0 ? (int) $this->product->weight_grams : null;
    }

    private function sku(): ?string
    {
        foreach (json_decode((string) ($this->product->variation ?? ''), true) ?: [] as $one) {
            if ($this->variant !== '' && ($one['type'] ?? null) === $this->variant && ($one['sku'] ?? '') !== '') {
                return (string) $one['sku'];
            }
        }

        return ($this->product->code ?? '') === '' ? null : (string) $this->product->code;
    }

    /** @return list<int> every level */
    public function categoryIds(): array
    {
        $listed = json_decode((string) ($this->product->category_ids ?? ''), true);
        $ids = array_map(static fn (mixed $one): int => (int) (is_array($one) ? ($one['id'] ?? 0) : $one), is_array($listed) ? $listed : []);

        return array_values(array_unique(array_filter([
            ...$ids, (int) ($this->product->category_id ?? 0), (int) ($this->product->sub_category_id ?? 0), (int) ($this->product->sub_sub_category_id ?? 0),
        ])));
    }
}
