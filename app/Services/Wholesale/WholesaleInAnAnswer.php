<?php

namespace App\Services\Wholesale;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Tells the app of a member what they pay for each product of an answer, in a field beside the ones there are.
 *
 * It is added to the finished answer: what the shop keeps in a cache or writes into an order is made of the same products, and must never hold the price of a group.
 */
final readonly class WholesaleInAnAnswer
{
    public const FIELD = 'wholesale';

    private const OF_A_PRODUCT = ['id', 'unit_price', 'discount', 'discount_type'];

    /** The product as an order keeps it: what it cost then is on the line of the order. */
    private const AS_IT_WAS_SOLD = 'product_details';

    public function __construct(private WholesaleBuyer $buyer, private WholesalePrices $prices)
    {
    }

    public function addTo(JsonResponse $answer): void
    {
        if ($this->buyer->group() === null) {
            return;
        }

        $data = $answer->getData();
        $told = $this->productsIn(part: $data);
        if ($told->isEmpty()) {
            return;
        }

        $steps = $this->stepsOf(productIds: $told->pluck('id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all());
        $told->each(static function (stdClass $product) use ($steps): void {
            if (!empty($steps[(int) $product->id])) {
                $product->{self::FIELD} = ['prices' => $steps[(int) $product->id]];
            }
        });
        $answer->setData($data);
    }

    /** @return Collection<int, stdClass> */
    private function productsIn(mixed $part): Collection
    {
        $found = collect();
        if ($part instanceof stdClass && collect(self::OF_A_PRODUCT)->every(static fn (string $field): bool => property_exists($part, $field))) {
            $found->push($part);
        }
        foreach (is_array($part) || $part instanceof stdClass ? $part : [] as $name => $inner) {
            if ($name !== self::AS_IT_WAS_SOLD) {
                $found = $found->concat($this->productsIn(part: $inner));
            }
        }

        return $found;
    }

    /** @param list<int> $productIds @return array<int, list<array{variant: string, from: int, price: float}>> */
    private function stepsOf(array $productIds): array
    {
        $this->prices->prepare(productIds: $productIds);

        return Product::query()->withoutGlobalScopes()->with(['digitalVariation', 'clearanceSale' => static fn ($sale) => $sale->active()])->whereIn('id', $productIds)->get()
            ->mapWithKeys(fn (Product $product): array => [$product->id => $this->prices->stepsOfEachKind(product: $product)])
            ->all();
    }
}
