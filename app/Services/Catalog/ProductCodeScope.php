<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Services\Marketplace\OutsideSellers;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Whether a SKU or a barcode names one product across the whole catalogue or only inside one country (GCC-14b).
 *
 * It is the only place that knows the switch (`gcc.catalog.country_scoped_codes`) and the column (`products.storefront_country`). The switch
 * ships off, and it acts as off until the products migration has run: every answer is then the global one the platform has always given.
 * Nothing is cached, so a gate always sees what the table holds now.
 */
final class ProductCodeScope
{
    public const FLAG = 'gcc.catalog.country_scoped_codes';

    /** What turning {@see FLAG} off again means once two countries share a code (M1-18). */
    public const OFF_IS_ONE_MARKET = 'gcc.catalog.off_is_one_market';

    private const TABLE = 'products';

    private const CANDIDATE_LIMIT = 50;

    public function enabled(): bool
    {
        return filter_var(config(self::FLAG, false), FILTER_VALIDATE_BOOLEAN) && StorefrontCatalog::columnReady();
    }

    /**
     * The country the add path writes for a product, asked of the same two builders the add paths build the row with, so what is checked is
     * what is stored.
     *
     * An ADMIN product takes the country the admin chose. A SELLER product takes the market the seller's request works in, which is
     * `SellerMarketScope::newProductAttributes()`: the seller names no country -- `$requestedCountry` is read for the admin alone -- but
     * their GRANT names one, and the v3 seller API and the vendor panel both write it. While this answered the table default for every
     * seller, a shop granted Dubai alone had its SKU held against the SAUDI catalogue and then written into Dubai: a code an existing
     * Dubai product already held passed the check, which is the single thing the country-scoped codes switch promises cannot happen.
     *
     * The default of the column is what is left: a seller with no grant, the v2 seller API (a token, no principal, and an insert that names
     * no market either), and every installation with the switch off, all of which keep the answer they have always had.
     */
    public function countryOfNewProduct(string $addedBy, mixed $requestedCountry = null): string
    {
        $attributes = $addedBy === 'admin'
            ? ProductCountry::newProductAttributes(requestedCountry: $requestedCountry)
            : app(SellerMarketScope::class)->newProductAttributes();

        return $attributes[StorefrontCatalog::COLUMN] ?? HomeCountry::code();
    }

    /** The country a stored product belongs to, or null when the row does not say. */
    public function countryOfProduct(?object $product): ?string
    {
        $country = $product?->{StorefrontCatalog::COLUMN};

        return is_string($country) && $country !== '' ? $country : null;
    }

    public function isCodeTaken(string $code, ?string $country, ?int $ignoreProductId = null): bool
    {
        return $this->isTaken(column: 'code', value: $code, country: $country, ignoreProductId: $ignoreProductId);
    }

    public function isBarcodeTaken(string $barcode, ?string $country, ?int $ignoreProductId = null): bool
    {
        return $this->isTaken(column: 'barcode', value: $barcode, country: $country, ignoreProductId: $ignoreProductId);
    }

    /** @param int|null $sellerId the shop that would hold it, null for the platform: see {@see self::uniqueRuleForBarcodeInTheShop()} */
    public function isBarcodeTakenInTheShop(string $barcode, ?string $country, ?int $sellerId): bool
    {
        return $this->isTaken(column: 'barcode', value: $barcode, country: $country, ignoreProductId: null, within: $this->ownersOfABarcode($sellerId));
    }

    /** A generated code is free where the product will be created: nowhere else matters once codes are per country. */
    public function generatedCodeIsFree(string $code, ?string $country): bool
    {
        return !$this->isCodeTaken(code: $code, country: $country);
    }

    public function uniqueRuleForCode(?string $country, ?int $ignoreProductId = null): Unique
    {
        return $this->uniqueRule(column: 'code', country: $country, ignoreProductId: $ignoreProductId);
    }

    /**
     * What a form asks of a barcode. It comes off a box, not from us: optional, and unique inside the shop in the product's country, so two
     * products of one till can never answer the same scan.
     *
     * @param int|null $sellerId the shop that would hold it, null for the platform
     * @return list<string|Unique>
     */
    public function rulesForBarcode(?string $country, ?int $sellerId, ?int $ignoreProductId = null): array
    {
        return ['nullable', 'string', 'regex:/^[a-zA-Z0-9\-]+$/', 'max:64', $this->uniqueRuleForBarcodeInTheShop(country: $country, sellerId: $sellerId, ignoreProductId: $ignoreProductId)];
    }

    public function uniqueRuleForBarcode(?string $country, ?int $ignoreProductId = null): Unique
    {
        return $this->uniqueRule(column: 'barcode', country: $country, ignoreProductId: $ignoreProductId);
    }

    /**
     * A barcode names an article, and where other sellers sell each of them may sell that article: it is then held once in a shop, whose till so finds one
     * product by it. A shop that sells alone holds it once.
     */
    public function uniqueRuleForBarcodeInTheShop(?string $country, ?int $sellerId, ?int $ignoreProductId = null): Unique
    {
        $rule = $this->uniqueRuleForBarcode(country: $country, ignoreProductId: $ignoreProductId);
        foreach ($this->ownersOfABarcode($sellerId) as $column => $value) {
            $rule->where($column, $value);
        }

        return $rule;
    }

    /** @return array<string, int|string> among whose products a barcode is looked for */
    private function ownersOfABarcode(?int $sellerId): array
    {
        return match (true) {
            OutsideSellers::areOff() => [],
            $sellerId === null => ['added_by' => 'admin'],
            default => ['added_by' => 'seller', 'user_id' => $sellerId],
        };
    }

    /**
     * The products a scanned value answers to among the products the caller hands over (the owner's own, already narrowed by the caller).
     * With the scope off the answer is the old one: the first product whose code is the value, never its barcode. With the scope on it is
     * every product of the country whose code or barcode is the value, lowest id first; more than one is an ambiguity for the caller to
     * answer, never a product to pick. A value that is missing, empty or not text answers nothing: read as null it would match every product
     * that has no barcode.
     *
     * @return Collection<int, \App\Models\Product>
     */
    public function scan(EloquentBuilder $ownedProducts, mixed $code, ?string $country): Collection
    {
        if (!$this->enabled()) {
            return $this->narrowToTheMarketLeftBehind($ownedProducts)->where(['code' => $code])->limit(1)->get();
        }

        if (!is_scalar($code) || (string) $code === '') {
            return new Collection();
        }

        return $this->restrictToCountry(query: $ownedProducts, country: $country)
            ->where(static fn (EloquentBuilder $match) => $match->where('code', $code)->orWhere('barcode', $code))
            ->orderBy('id')
            ->limit(self::CANDIDATE_LIMIT)
            ->get();
    }

    /** @return Collection<int, Product> the other products of its country that carry the barcode of this one, whichever shop sells them */
    public function othersWithTheBarcodeOf(Product $product, int $most): Collection
    {
        return $this->restrictToCountry(query: Product::query(), country: $this->countryOfProduct($product))
            ->where('barcode', $product->barcode)->whereKeyNot($product->id)->orderBy('id')->limit($most)->get(['id', 'name', 'added_by', 'user_id']);
    }

    /** Whether the country a scan names can be used: any configured country, open or not, or none. Without the scope nothing in the request counts. */
    public function isScanCountryAllowed(mixed $requestedCountry): bool
    {
        return !$this->enabled()
            || $requestedCountry === null
            || $requestedCountry === ''
            || (is_string($requestedCountry) && in_array($requestedCountry, ProductCountry::options(), true));
    }

    /** The country a scan is narrowed to: the one it names, else the default storefront's. Null while the scope does not apply. */
    public function countryOfScan(mixed $requestedCountry): ?string
    {
        if (!$this->enabled()) {
            return null;
        }

        return $this->isScanCountryAllowed($requestedCountry) && is_string($requestedCountry) && $requestedCountry !== '' ? $requestedCountry : ProductCountry::defaultCountry();
    }

    /**
     * The country an order belongs to: orders carry none, it follows from their lines, and only when every line is a product of one country.
     * Null while the scope does not apply and for an order whose lines name none, two, or a product that is gone or has no country.
     */
    public function countryOfOrder(int|string|null $orderId): ?string
    {
        if ($orderId === null || !$this->enabled()) {
            return null;
        }

        $countries = DB::table('order_details')
            ->leftJoin(self::TABLE, self::TABLE . '.id', '=', 'order_details.product_id')
            ->where('order_details.order_id', $orderId)
            ->distinct()
            ->pluck(self::TABLE . '.' . StorefrontCatalog::COLUMN);

        return $countries->count() === 1 && is_string($countries->first()) && $countries->first() !== '' ? $countries->first() : null;
    }

    /**
     * The country of the store products a fulfilment provider's items are matched to. Provider connections have no country of their own yet, so
     * every one serves the default storefront's. Null while the scope does not apply.
     */
    public function countryOfProviderProducts(): ?string
    {
        return $this->enabled() ? ProductCountry::defaultCountry() : null;
    }

    /**
     * Whether a routing rule written for a SKU may fire for a line whose product is in the given country. A rule that names a country is for that
     * country's products; a rule that names none was written when the platform had one country, so it is for the default storefront's. A product
     * of no known country satisfies no SKU rule. Always true while the scope does not apply.
     */
    public function skuRuleAppliesTo(?string $ruleCountry, ?string $productCountry): bool
    {
        if (!$this->enabled()) {
            return true;
        }

        $ruleCountry = $ruleCountry === null ? '' : strtoupper(trim($ruleCountry));

        return $productCountry === ($ruleCountry === '' ? ProductCountry::defaultCountry() : $ruleCountry);
    }

    /**
     * The country of each of the given products, by product id, while the scope applies. A product that is gone, or has no country, is not in it.
     *
     * @param list<int> $productIds
     * @return array<int, string>
     */
    public function countriesOfProducts(array $productIds): array
    {
        if ($productIds === [] || !$this->enabled()) {
            return [];
        }

        return DB::table(self::TABLE)->whereIn('id', $productIds)->pluck(StorefrontCatalog::COLUMN, 'id')
            ->map(static fn ($country): string => (string) $country)
            ->filter(static fn (string $country): bool => $country !== '')
            ->all();
    }

    /** What a picker row adds to a product's label so that two countries' products of one name can be told apart: nothing unless the scope applies. */
    public function countryTag(object $product): string
    {
        $country = $this->enabled() ? $this->countryOfProduct($product) : null;

        return $country === null ? '' : ' (' . StorefrontChoice::nameOf(country: $country) . ')';
    }

    /**
     * The columns a picker reads. The country joins them while the scope applies, so that the rows can be tagged; before that no query mentions the column.
     *
     * @param list<string> $columns
     * @return list<string>
     */
    public function pickerColumns(array $columns): array
    {
        return $this->enabled() ? [...$columns, StorefrontCatalog::COLUMN] : $columns;
    }

    /**
     * The rows of a picker that answers JSON, each with the label of its product's country (`country_tag`) while the scope applies, so that a script can
     * tell two products of one name or code apart. The country column itself is not handed on. Without the scope the rows are returned as they are.
     *
     * @param Collection<int, object> $rows rows read with pickerColumns()
     * @return Collection<int, object|array<string, mixed>>
     */
    public function tagPickerRows(Collection $rows): Collection
    {
        if (!$this->enabled()) {
            return $rows;
        }

        return $rows->map(fn (object $row): array => [...Arr::except((array) $row, StorefrontCatalog::COLUMN), 'country_tag' => $this->countryTag($row)]);
    }

    /** Keeps a products query to one country while the scope applies. With no country, or before the scope applies, the query is as it was. */
    public function restrictToCountry(EloquentBuilder|QueryBuilder $query, ?string $country): EloquentBuilder|QueryBuilder
    {
        if (!$this->scopesTo($country)) {
            return $query;
        }

        return $query->where(self::TABLE . '.' . StorefrontCatalog::COLUMN, $country);
    }

    /** @param array<string, int|string> $within */
    private function isTaken(string $column, string $value, ?string $country, ?int $ignoreProductId, array $within = []): bool
    {
        $holders = $this->restrictToCountry(query: DB::table(self::TABLE), country: $country)->where($column, $value)->where($within);

        return $holders
            ->when($ignoreProductId !== null, static fn (QueryBuilder $query) => $query->where('id', '!=', $ignoreProductId))
            ->exists();
    }

    private function uniqueRule(string $column, ?string $country, ?int $ignoreProductId): Unique
    {
        $rule = Rule::unique(self::TABLE, $column);
        if ($this->scopesTo($country)) {
            $rule->where(StorefrontCatalog::COLUMN, $country);
        }

        return $rule->ignore($ignoreProductId, 'id');
    }

    /** A product whose country is not known is checked against every country: refusing a code that is free is safe, accepting one that is held is not. */
    private function scopesTo(?string $country): bool
    {
        return $country !== null && $country !== '' && $this->enabled();
    }

    /**
     * Keeps a scan to the market left behind once the scope has been turned OFF AGAIN, or returns the query untouched while nothing is
     * left behind (M1-18).
     *
     * Off means a code names one product across the whole table again, which is why the runbook of GCC-14b has to say "never switch the
     * codes switch off once two countries share a code": the till in Riyadh scans a box and is answered the Dubai product that carries the
     * same code -- a product of a market this operator does not sell in. A switch somebody is told never to use is not a switch.
     *
     * With `gcc.catalog.off_is_one_market` on, off means ONE MARKET: the scan reads the default market's products and the market that was
     * added cannot answer it. Only the ROWS it may reach change. The shape of the answer is still the one off gives -- the code and never
     * the barcode, one product and never an ambiguity list -- because this is a kill switch for the exposure and not a way of
     * half-enabling the feature, and a caller that learned to expect one row must not start receiving two.
     *
     * Uniqueness is not narrowed here on purpose: with the feature off a code is taken when any country holds it, and refusing a code that
     * is free is safe where accepting one that is held is not. It ships off and is inert before the products column exists, so a platform
     * that never ran the storefront migration scans exactly as it always did.
     */
    private function narrowToTheMarketLeftBehind(EloquentBuilder $query): EloquentBuilder
    {
        if (!filter_var(config(self::OFF_IS_ONE_MARKET, false), FILTER_VALIDATE_BOOLEAN) || !StorefrontCatalog::columnReady()) {
            return $query;
        }

        return $query->where(self::TABLE . '.' . StorefrontCatalog::COLUMN, ProductCountry::defaultCountry());
    }
}
