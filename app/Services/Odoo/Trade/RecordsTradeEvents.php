<?php

namespace App\Services\Odoo\Trade;

use App\Enums\Odoo\OdooDomain;
use App\Models\Category;
use App\Models\Product;
use App\Models\ShippingAddress;
use App\Models\Supplier;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Contracts\ShopOutbox;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Trade\Catalogue\LinesOfAProduct;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\Partners\TellsPartners;
use App\Services\Odoo\Trade\Prices\TellsPrices;
use App\Services\Privacy\ClosedAccounts;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Notes, in the transaction of the change itself, that something Odoo is told of has changed. While no scope is open for a domain it writes nothing and asks nothing more.
 *
 * A piece sold or a page rewritten is no news: only the columns that are told are looked at.
 */
final readonly class RecordsTradeEvents
{
    private const OF_A_PRODUCT = [
        'name', 'code', 'barcode', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'unit', 'weight_grams', 'hs_code', 'colors', 'choice_options', 'thumbnail', 'product_type',
        'storefront_country', 'added_by',
    ];

    private const OF_A_PRICE = ['unit_price', 'discount', 'discount_type'];

    private const OF_A_CUSTOMER = ['name', 'f_name', 'l_name', 'email', 'phone'];

    private const OF_AN_ADDRESS = ['contact_person_name', 'address', 'city', 'zip', 'phone', 'district', 'country', 'is_billing'];

    private const OF_A_SUPPLIER = ['name', 'email', 'phone', 'tax_number', 'address', 'status'];

    public function __construct(private Application $app)
    {
    }

    public function productSaved(Product $product): void
    {
        if ($this->isNews($product, self::OF_A_PRODUCT) || $this->variantsChanged(product: $product, field: 'sku')) {
            $this->recordProduct(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_CHANGED, product: $product);
        }
        if ($this->isNews($product, self::OF_A_PRICE) || $this->variantsChanged(product: $product, field: 'price')) {
            $this->recordProduct(domain: OdooDomain::Prices, name: TellsPrices::CHANGED, product: $product);
        }
    }

    public function productDeleted(Product $product): void
    {
        $this->recordProduct(domain: OdooDomain::Catalogue, name: TellsCatalogue::PRODUCT_GONE, product: $product);
    }

    public function categorySaved(Category $category): void
    {
        if ($category->wasChanged('name')) {
            $this->recordInEveryScope(domain: OdooDomain::Catalogue, name: TellsCatalogue::CATEGORY_CHANGED, type: 'category', id: $category->id);
        }
    }

    /** `App\User` and `App\Models\User` are one row of one table. */
    public function customerSaved(Model $customer): void
    {
        if ($this->isNews($customer, self::OF_A_CUSTOMER)) {
            $isClosed = str_ends_with((string) $customer->getAttribute('email'), ClosedAccounts::EMAIL_DOMAIN);
            $this->recordInEveryScope(domain: OdooDomain::Partners, name: $isClosed ? TellsPartners::CUSTOMER_GONE : TellsPartners::CUSTOMER_CHANGED, type: 'customer', id: $customer->getKey());
        }
    }

    public function customerDeleted(Model $customer): void
    {
        $this->recordInEveryScope(domain: OdooDomain::Partners, name: TellsPartners::CUSTOMER_GONE, type: 'customer', id: $customer->getKey());
    }

    public function addressSaved(ShippingAddress $address): void
    {
        if ($this->isNews($address, self::OF_AN_ADDRESS) && !$address->is_guest) {
            $this->recordInEveryScope(domain: OdooDomain::Partners, name: TellsPartners::ADDRESS_CHANGED, type: 'customer_address', id: $address->id, orderedBy: "customer:{$address->customer_id}");
        }
    }

    public function supplierSaved(Supplier $supplier): void
    {
        if ($supplier->seller_id === null && $this->isNews($supplier, self::OF_A_SUPPLIER)) {
            $this->recordInEveryScope(domain: OdooDomain::Partners, name: TellsPartners::SUPPLIER_CHANGED, type: 'supplier', id: $supplier->id);
        }
    }

    public function supplierDeleted(Supplier $supplier): void
    {
        if ($supplier->seller_id === null) {
            $this->recordInEveryScope(domain: OdooDomain::Partners, name: TellsPartners::SUPPLIER_CHANGED, type: 'supplier', id: $supplier->id);
        }
    }

    /** A person decided something about a record of ours, so it is told as if it had changed. */
    public function tellAgain(OdooDomain $domain, LocalRef $of): void
    {
        if ($of->type === 'product') {
            $product = Product::withoutGlobalScopes()->find($of->id);
            if ($product !== null) {
                $this->recordProduct(domain: $domain, name: $domain === OdooDomain::Prices ? TellsPrices::CHANGED : TellsCatalogue::PRODUCT_CHANGED, product: $product);
            }

            return;
        }
        $name = match ($of->type) {
            'category' => TellsCatalogue::CATEGORY_CHANGED,
            'customer' => TellsPartners::CUSTOMER_CHANGED,
            'customer_address' => TellsPartners::ADDRESS_CHANGED,
            'supplier' => TellsPartners::SUPPLIER_CHANGED,
            default => null,
        };
        if ($name !== null) {
            $this->recordInEveryScope(domain: $domain, name: $name, type: $of->type, id: $of->id);
        }
    }

    /** @param string|null $version what makes this telling one; a save is always a new one, for A that became B and A again was told twice */
    public function recordProduct(OdooDomain $domain, string $name, Product $product, ?string $version = null): void
    {
        if ($this->isWatched($domain)) {
            $this->app->make(ShopOutbox::class)->record(new ShopEvent(
                domain: $domain, name: $name, of: new LocalRef(type: 'product', id: (string) $product->id, version: $version ?? self::version()), orderedBy: "product:{$product->id}",
                storefrontCountry: $product->{StorefrontCatalog::COLUMN} ?: null,
            ));
        }
    }

    /** Names, people and suppliers belong to no market, so each company that keeps them is told. */
    public function recordInEveryScope(OdooDomain $domain, string $name, string $type, int|string $id, string $orderedBy = '', ?string $version = null): void
    {
        if (!$this->isWatched($domain)) {
            return;
        }
        $version ??= self::version();
        foreach ($this->app->make(Scopes::class)->openFor($domain) as $scope) {
            $this->app->make(ShopOutbox::class)->record(new ShopEvent(
                domain: $domain, name: $name, of: new LocalRef(type: $type, id: (string) $id, version: $version), orderedBy: $orderedBy ?: "{$type}:{$id}",
                storefrontCountry: $scope->storefrontCountry ?: null, legalEntityId: $scope->legalEntityId, channel: $scope->channel,
            ));
        }
    }

    public function isWatched(OdooDomain $domain): bool
    {
        return $this->app->make(Scopes::class)->openFor($domain) !== [];
    }

    /** @param list<string> $columns */
    private function isNews(Model $row, array $columns): bool
    {
        return $row->wasRecentlyCreated || $row->wasChanged($columns);
    }

    private function variantsChanged(Product $product, string $field): bool
    {
        if (!$product->wasChanged('variation')) {
            return false;
        }
        $told = static fn (mixed $variation): array => array_map(static fn (mixed $variant): array => Arr::only((array) $variant, ['type', $field]), LinesOfAProduct::list($variation));

        return $told($product->getPrevious()['variation'] ?? null) != $told($product->variation);
    }

    private static function version(): string
    {
        return strtolower((string) Str::ulid());
    }
}
