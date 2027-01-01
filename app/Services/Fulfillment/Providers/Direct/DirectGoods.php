<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\DirectGood;
use App\Models\Product;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderCurrency;
use Illuminate\Support\Facades\DB;

/**
 * Which SKU of a company is which product and variant of the shop, kept for each account by itself.
 *
 * The same code on both sides is proposed and no more: a person agrees, and only then is an order for it put to the company. Making a product there says
 * what it is called and adds nothing to any stock: goods are there when the company counted them.
 */
class DirectGoods
{
    private const MOST_PAGES = 200;

    public function __construct(
        private readonly DirectCompanies $companies,
        private readonly ProviderCurrency $currency,
    ) {
    }

    /** @return array{listed: int, proposed: int} @throws DirectRefusal */
    public function propose(int $accountId): array
    {
        $account = $this->companies->opened($accountId, DirectService::Fulfilment, CarrierOperation::ReadCatalogue);
        $warehouse = $this->companies->warehouse($account);
        $listed = $proposed = 0;
        for ($page = 1; $page <= self::MOST_PAGES; $page++) {
            $answer = $warehouse->listed($account, $page);
            $ours = $this->ourCodes(array_column($answer['rows'], 'sku'));
            foreach ($answer['rows'] as $row) {
                $listed++;
                $mine = $ours[$row['sku']] ?? [];
                if (count($mine) === 1 && !$this->isTaken($accountId, $mine[0], $row['sku'])) {
                    DirectGood::create(['carrier_account_id' => $accountId, 'company_sku' => $row['sku'], 'company_title' => $row['title'] === null ? null : mb_substr($row['title'], 0, 255)] + $mine[0]);
                    $proposed++;
                }
            }
            if ($answer['is_last']) {
                break;
            }
        }

        return ['listed' => $listed, 'proposed' => $proposed];
    }

    public function agree(int $goodId, int $by): void
    {
        $this->decide($goodId, DirectGood::AGREED, $by);
    }

    public function refuse(int $goodId, int $by): void
    {
        $this->decide($goodId, DirectGood::REFUSED, $by);
    }

    /** A pair a person names, where the codes differ. @throws DirectRefusal where either side of it belongs to another pair */
    public function pair(int $accountId, int $productId, string $variant, string $companySku, int $by): DirectGood
    {
        $this->companies->warehouse($this->companies->accountOrRefuse($accountId, DirectService::Fulfilment));
        $product = Product::withoutGlobalScopes()->find($productId);
        if ($product === null || ($variant !== '' && self::variantOf($product, $variant) === null)) {
            throw DirectRefusal::because('direct_no_such_product');
        }

        return DB::transaction(function () use ($accountId, $productId, $variant, $companySku, $by): DirectGood {
            $mine = ['product_id' => $productId, 'variant_key' => $variant];
            $own = DirectGood::where('carrier_account_id', $accountId)->where($mine)->lockForUpdate()->first();
            if (DirectGood::where('carrier_account_id', $accountId)->where('company_sku', $companySku)->whereKeyNot($own->id ?? 0)->where('state', '!=', DirectGood::REFUSED)->lockForUpdate()->exists()) {
                throw DirectRefusal::because('direct_sku_belongs_to_another_product', $companySku);
            }
            DirectGood::where('carrier_account_id', $accountId)->where('company_sku', $companySku)->whereKeyNot($own->id ?? 0)->delete();

            return DirectGood::updateOrCreate(['carrier_account_id' => $accountId] + $mine, ['company_sku' => $companySku, 'state' => DirectGood::AGREED, 'decided_by' => $by, 'decided_at' => now()]);
        });
    }

    /** Makes the product at the company under the shop's own code. @throws DirectRefusal where nothing was made, or it is not known */
    public function makeThere(int $accountId, int $productId, string $variant, int $by): DirectGood
    {
        $account = $this->companies->opened($accountId, DirectService::Fulfilment, CarrierOperation::WriteGoods);
        $warehouse = $this->companies->warehouse($account);
        $product = Product::withoutGlobalScopes()->find($productId) ?? throw DirectRefusal::because('direct_no_such_product');
        $kind = $variant === '' ? [] : (self::variantOf($product, $variant) ?? throw DirectRefusal::because('direct_no_such_product'));
        $sku = trim((string) ($kind['sku'] ?? $product->code));
        if ($sku === '' || $this->isTaken($accountId, ['product_id' => $productId, 'variant_key' => $variant], $sku)) {
            throw DirectRefusal::because('direct_sku_belongs_to_another_product', $sku);
        }

        $answer = $warehouse->make($account, $this->factsOf($account, $product, $kind, $sku, $variant));
        if (!$answer->ok()) {
            throw DirectRefusal::because($answer->isUnknown() ? 'direct_read_the_list_before_asking_again' : 'direct_company_refused', (string) $answer->message);
        }

        return $this->pair($accountId, $productId, $variant, $sku, $by);
    }

    /** The company's SKU of a product and variant, or null where nobody has agreed to one. */
    public function skuOf(int $accountId, ?int $productId, ?string $variant): ?string
    {
        return $productId === null ? null : DirectGood::where('carrier_account_id', $accountId)->where('product_id', $productId)->where('variant_key', (string) $variant)
            ->where('state', DirectGood::AGREED)->value('company_sku');
    }

    private function decide(int $goodId, string $state, int $by): void
    {
        DirectGood::findOrFail($goodId)->update(['state' => $state, 'decided_by' => $by, 'decided_at' => now()]);
    }

    /** @param array{product_id: int, variant_key: string} $mine */
    private function isTaken(int $accountId, array $mine, string $sku): bool
    {
        return DirectGood::where('carrier_account_id', $accountId)->where(static fn ($pairs) => $pairs->where('company_sku', $sku)->orWhere(static fn ($own) => $own->where($mine)))->exists();
    }

    /** @param list<string> $skus @return array<string, list<array{product_id: int, variant_key: string}>> */
    private function ourCodes(array $skus): array
    {
        $wanted = array_flip($skus);
        $found = [];
        $keep = static function (string $sku, int $productId, string $variant) use (&$found, $wanted): void {
            if (isset($wanted[$sku])) {
                $found[$sku][] = ['product_id' => $productId, 'variant_key' => $variant];
            }
        };
        foreach (Product::withoutGlobalScopes()->where('product_type', 'physical')->select(['id', 'code', 'variation'])->lazyById(500) as $product) {
            $variants = self::variantsOf($product);
            if ($variants === []) {
                $keep((string) $product->code, (int) $product->id, '');
            }
            foreach ($variants as $one) {
                $keep((string) ($one['sku'] ?? ''), (int) $product->id, (string) ($one['type'] ?? ''));
            }
        }

        return $found;
    }

    /** @param array<string, mixed> $kind @return array{sku: string, title: string, description: string, image: string, price: float, cost: float|null, weight_grams: int|null} */
    private function factsOf(ProviderConfig $account, Product $product, array $kind, string $sku, string $variant): array
    {
        $money = $this->currency->forMarket($account->country);
        $price = $money->code() === $account->string('currency') ? $money->fromStored((float) ($kind['price'] ?? $product->unit_price)) : null;
        $cost = $money->fromStored((float) $product->purchase_price);
        $image = $product->thumbnail_full_url['path'] ?? '';

        return [
            'sku' => $sku,
            'title' => mb_substr(trim($product->getRawOriginal('name') . ($variant === '' ? '' : ' ' . $variant)), 0, 200),
            'description' => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $product->getRawOriginal('details'))))),
            'image' => is_string($image) ? $image : '',
            'price' => $price ?? throw DirectRefusal::because('direct_currency_is_another'),
            'cost' => $cost,
            'weight_grams' => is_numeric($product->weight_grams) && $product->weight_grams > 0 ? (int) $product->weight_grams : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function variantsOf(Product $product): array
    {
        $kept = $product->getRawOriginal('variation');
        $variants = is_string($kept) ? json_decode($kept, true) : $kept;

        return is_array($variants) ? array_values(array_filter($variants, is_array(...))) : [];
    }

    /** @return array<string, mixed>|null */
    private static function variantOf(Product $product, string $variant): ?array
    {
        return collect(self::variantsOf($product))->firstWhere('type', $variant);
    }
}
