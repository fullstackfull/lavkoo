<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\HowItIsPaid;
use App\Enums\Fulfillment\ParcelJob;
use App\Models\Product;
use App\Services\Fulfillment\Decision\Trying\DraftOfAnOrder;
use App\Services\Fulfillment\Decision\Trying\TriedOrder;
use App\Services\Fulfillment\Decision\Trying\TryingTheRules;
use Illuminate\Validation\Rules\Enum;

/** An order made up on a page. Of a product named there its own facts are read; what nobody typed stays unknown, and the answer says so. */
final readonly class OrderToTry
{
    /** @return array<string, list<mixed>> what may be typed */
    public static function asked(): array
    {
        return [
            'job' => ['sometimes', 'required', new Enum(ParcelJob::class)],
            'market' => ['nullable', 'string', 'size:2'],
            'seller' => ['nullable', 'integer', 'min:0'],
            'from' => ['nullable', 'string', 'size:2'],
            'to' => ['nullable', 'string', 'size:2'],
            'governorate' => ['nullable', 'integer'],
            'city' => ['nullable', 'integer'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'held_by' => ['nullable', 'string', 'max:60'],
            'product' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'weight' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'speed' => ['nullable', 'in:normal,fast,scheduled'],
            'paid' => ['nullable', new Enum(HowItIsPaid::class)],
            'cash' => ['nullable', 'numeric', 'min:0'],
            'customer_pays' => ['nullable', 'numeric', 'min:0'],
            'choice' => ['nullable', 'string', 'max:120'],
            'brought_by' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function __construct(private TryingTheRules $trying)
    {
    }

    /** @param array<string, mixed> $typed what passed `asked()` */
    public function tried(array $typed): TriedOrder
    {
        $product = $this->product($typed);
        [$choice, $service] = RuleAsWritten::accountAndService($typed['choice'] ?? '');
        $currency = $typed['currency'] ?? null;
        $isDelivery = ($typed['job'] ?? ParcelJob::Deliver->value) === ParcelJob::Deliver->value;
        [$broughtBy, $broughtByService] = $isDelivery ? [null, null] : RuleAsWritten::accountAndService($typed['brought_by'] ?? '');

        return $this->trying->tryOrder(DraftOfAnOrder::parcel([
            'job' => $typed['job'] ?? null, 'seller' => ['market' => $typed['market'] ?? null, 'seller_id' => $typed['seller'] ?? 0],
            'from' => $typed['from'] ?? null,
            'to' => ['country' => $typed['to'] ?? null, 'governorate_id' => $typed['governorate'] ?? null, 'city_id' => $typed['city'] ?? null, 'postcode' => $typed['postcode'] ?? null],
            'lines' => [[
                'product_id' => $product?->id ?? 0, 'quantity' => $typed['quantity'] ?? 1, 'sku' => $product?->code, 'brand_id' => $product?->brand_id,
                'category_ids' => $product === null ? null : array_values(array_filter([$product->category_id, $product->sub_category_id, $product->sub_sub_category_id])),
                'weight_grams' => $typed['weight'] ?? null, 'value' => $typed['value'] ?? null,
            ]],
            'payment' => ['how' => $typed['paid'] ?? null, 'cash' => $typed['cash'] ?? null, 'cash_currency' => $currency],
            'held_by' => $typed['held_by'] ?? null, 'currency' => $currency, 'speed' => $typed['speed'] ?? null, 'choice' => $choice, 'choice_service' => $service, 'customer_pays' => $typed['customer_pays'] ?? null,
            'brought_by' => $broughtBy, 'brought_by_service' => $broughtByService,
        ]));
    }

    /** @param array<string, mixed> $typed */
    public function product(array $typed): ?Product
    {
        return empty($typed['product']) ? null : Product::query()->find($typed['product'], ['id', 'name', 'code', 'brand_id', 'category_id', 'sub_category_id', 'sub_sub_category_id']);
    }
}
