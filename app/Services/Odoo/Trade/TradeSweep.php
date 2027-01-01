<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Trade\Catalogue\Line;
use App\Services\Odoo\Trade\Catalogue\LinesOfAProduct;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use App\Services\Odoo\Trade\Catalogue\ProductFacts;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\Partners\PartnerFacts;
use App\Services\Odoo\Trade\Partners\TellsPartners;
use App\Services\Odoo\Trade\Prices\MarketMoney;
use App\Services\Odoo\Trade\Prices\TakesPrices;
use App\Services\Odoo\Trade\Prices\TellsPrices;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds what changed without anybody saying so: many screens and sheets write a table of the shop directly. It compares with what was last agreed, asks Odoo nothing, and notes only what
 * differs. A product that was never told is noted only where the scope says that all of them are to be.
 */
final readonly class TradeSweep
{
    private const AT_ONCE = 200;

    public function __construct(
        private Scopes $scopes,
        private LinkBook $links,
        private TradeDoor $door,
        private RecordsTradeEvents $events,
        private TellsCatalogue $catalogue,
        private LinesOfAProduct $lines,
        private ProductFacts $facts,
        private MarketMoney $money,
    ) {
    }

    /** @return int how many events were noted */
    public function run(): int
    {
        $noted = 0;
        foreach ([OdooDomain::Catalogue, OdooDomain::Prices] as $domain) {
            foreach ($this->scopes->openFor($domain) as $scope) {
                $noted += $this->door->isOpen(scope: $scope, domain: $domain) ? $this->products(scope: $scope, domain: $domain) : 0;
            }
        }

        return $noted + $this->suppliers();
    }

    private function products(OdooScope $scope, OdooDomain $domain): int
    {
        $noted = 0;
        $products = Product::withoutGlobalScopes()
            ->when($scope->storefrontCountry !== '' && StorefrontCatalog::columnReady(), static fn (Builder $query) => $query->where(StorefrontCatalog::COLUMN, $scope->storefrontCountry));
        foreach ($products->lazyById(self::AT_ONCE) as $product) {
            if (!$this->catalogue->isTold(scope: $scope, product: $product)) {
                continue;
            }
            $news = $domain === OdooDomain::Catalogue ? $this->newsOf(scope: $scope, product: $product) : $this->priceNewsOf(scope: $scope, product: $product);
            if ($news !== null) {
                $this->events->recordProduct(domain: $domain, name: $domain === OdooDomain::Catalogue ? TellsCatalogue::PRODUCT_CHANGED : TellsPrices::CHANGED, product: $product, version: self::version($news));
                $noted++;
            }
        }

        return $noted;
    }

    /** @return array<string, mixed>|null what differs from what was agreed */
    private function newsOf(OdooScope $scope, Product $product): ?array
    {
        if ($this->links->remoteOf(scope: $scope, local: TellsCatalogue::ref($product->id), model: OdooTemplates::TEMPLATE) === null) {
            return $this->door->isOn(scope: $scope, domain: OdooDomain::Catalogue, setting: 'tell_every_product') ? ['new' => $product->id] : null;
        }
        $agreed = $this->links->lastAgreed(scope: $scope, local: TellsCatalogue::ref($product->id), model: OdooTemplates::TEMPLATE);
        $news = self::differing(held: $this->facts->ofTheShop(scope: $scope, product: $product), agreed: $agreed);
        foreach ($this->lines->of($product) ?? [] as $line) {
            $news += self::differing(held: [($line->key === '' ? 'code' : 'variant_sku') => $line->sku], agreed: $this->agreedOf(scope: $scope, product: $product, line: $line), of: $line->key);
        }

        return $news === [] ? null : $news;
    }

    /** @return array<string, mixed>|null */
    private function priceNewsOf(OdooScope $scope, Product $product): ?array
    {
        $currency = $this->money->currencyOf($scope);
        $news = [];
        foreach ($currency === null ? [] : ($this->lines->of($product) ?? []) as $line) {
            $full = $this->money->shown(product: $product, stored: $line->price, currency: $currency);
            if ($full !== null && $full !== '0' && $this->links->remoteOf(scope: $scope, local: TellsCatalogue::ref(productId: $product->id, line: $line->key), model: OdooTemplates::VARIANT) !== null) {
                $held = ['price' => $this->money->afterItsDiscount(product: $product, price: $full, currency: $currency)];
                $news += self::differing(held: $held, agreed: array_intersect_key($this->agreedOf(scope: $scope, product: $product, line: $line), [TakesPrices::AGREED => true]), of: $line->key);
                $offer = $this->money->clearance(product: $product, price: $full, currency: $currency);
                $told = $this->links->lastAgreed(scope: $scope, local: new LocalRef(type: 'offer', id: (string) $product->id, line: $line->key), model: 'product.pricelist.item');
                if (($offer['price'] ?? null) !== ($told['price'] ?? null)) {
                    $news["offer:{$line->key}"] = [$offer['price'] ?? null, $told['price'] ?? null];
                }
            }
        }

        return $news === [] ? null : $news;
    }

    private function suppliers(): int
    {
        $noted = 0;
        foreach ($this->scopes->openFor(OdooDomain::Partners) as $scope) {
            foreach (Supplier::whereNull('seller_id')->lazyById(self::AT_ONCE) as $supplier) {
                $local = new LocalRef(type: 'supplier', id: (string) $supplier->id);
                $isTied = $this->links->remoteOf(scope: $scope, local: $local, model: PartnerFacts::MODEL) !== null;
                $news = $isTied ? self::differing(held: PartnerFacts::ofASupplier($supplier), agreed: $this->links->lastAgreed(scope: $scope, local: $local, model: PartnerFacts::MODEL)) : [];
                if ($news !== []) {
                    $this->events->recordInEveryScope(domain: OdooDomain::Partners, name: TellsPartners::SUPPLIER_CHANGED, type: 'supplier', id: $supplier->id, version: self::version($news));
                    $noted++;
                }
            }
        }

        return $noted;
    }

    /** @return array<string, mixed> */
    private function agreedOf(OdooScope $scope, Product $product, Line $line): array
    {
        return $this->links->lastAgreed(scope: $scope, local: TellsCatalogue::ref(productId: $product->id, line: $line->key), model: OdooTemplates::VARIANT);
    }

    /** @param array<string, string|null> $held @param array<string, mixed> $agreed @return array<string, array{0: string|null, 1: mixed}> */
    private static function differing(array $held, array $agreed, string $of = ''): array
    {
        $news = [];
        foreach ($held as $field => $value) {
            if ($value !== null && ($agreed[$field] ?? null) !== $value) {
                $news["{$of}:{$field}"] = [$value, $agreed[$field] ?? null];
            }
        }

        return $news;
    }

    /** The same difference is noted once, however often the sweep comes by. @param array<string, mixed> $news */
    private static function version(array $news): string
    {
        return 'sweep-' . substr(sha1(json_encode($news, JSON_THROW_ON_ERROR)), 0, 20);
    }
}
