<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\Fulfillment\Support\SafeToast;
use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Controller;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderPriceChange;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Data\ImportResult;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\Providers\M5azn\M5aznFieldMaps;
use App\Services\Fulfillment\Providers\M5azn\M5aznProductImporter;
use App\Services\Fulfillment\Support\PricesOfAnAccount;
use App\Services\Fulfillment\Support\ProductsOfAnAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderCurrency;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCurrency;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** M5AZN: the products it supplies to one of its accounts, their cost against our selling price, and price history. */
class M5aznProductsController extends Controller
{
    public function __construct(
        private readonly M5aznProductImporter $importer,
        private readonly FieldMapStore $fieldMaps,
        private readonly ProviderCurrency $currency,
        private readonly StorefrontCurrency $currencies,
        private readonly StaffCountryScope $staffScope,
    ) {
        // Slice 6 of the staff country scopes (GCC-14c): what an account supplies becomes a product of the country the account is of, so its
        // catalogue belongs to that country, and the platform-wide account's to nobody who works with some countries only. Inert while the switch
        // is off.
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $page = $this->pageOf($request);
        $config = $page->configOf(ProviderCode::M5azn);
        $status = (string) $request->query('status', '');
        $items = $this->itemsOf($page)
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->when($request->filled('q'), static fn ($query) => $query->where(static fn ($inner) => $inner
                ->where('name', 'like', '%' . $request->query('q') . '%')->orWhere('sku', 'like', '%' . $request->query('q') . '%')->orWhere('external_id', $request->query('q'))))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $products = DB::table('products')->whereIn('id', $items->pluck('product_id')->filter())->get()->keyBy('id');
        $mappings = $this->mappingsOf($page)->whereIn('product_id', $items->pluck('product_id')->filter())->get()->groupBy('product_id');
        // What the account is billed in, which is what its costs are stated in (c:350).
        $currency = WhatACourierIsPaidIn::settledBy($config)[0];
        $decimals = $this->currencies->decimalsOf($currency);

        $rows = $items->getCollection()->map(function (ProviderCatalogItem $item) use ($products, $mappings, $config, $decimals): array {
            $product = $products[$item->product_id] ?? null;
            $mapping = $mappings[$item->product_id][0] ?? null;
            $price = $product === null ? null : $this->sellingPrice(product: $product, account: $config);
            $cost = $mapping?->supplier_cost === null ? null : (float) $mapping->supplier_cost;

            return [
                'item' => $item,
                'product' => $product,
                'mapping' => $mapping,
                'sellingPrice' => $price,
                'cost' => $cost,
                'margin' => $price !== null && $cost !== null ? round($price - $cost, $decimals) : null,
                'marginPercent' => $price !== null && $cost !== null && $price > 0 ? round(($price - $cost) / $price * 100, 1) : null,
            ];
        });

        return view('admin-views.fulfillment.m5azn-products', [
            'rows' => $rows,
            'paginator' => $items,
            'status' => $status,
            'page' => $page,
            'accountChoices' => AccountOfThePage::choices(withThePlatformWideOne: !$this->staffScope->restricts()),
            'config' => $config,
            'catalogMapVerified' => $this->fieldMaps->forAccount($config->account())->get(ProviderCode::M5azn, M5aznFieldMaps::CATALOG)->verified,
            'priceChanges' => $this->priceChangesOf($page, $config),
            'currency' => $currency,
            'decimals' => $decimals,
            'counts' => $this->itemsOf($page)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function import(Request $request, int $item): RedirectResponse
    {
        $this->itemsOf($this->pageOf($request))->findOrFail($item);
        $result = $this->importer->import($item, auth('admin')->id(), force: $request->boolean('force'));
        $this->report($result);

        return back();
    }

    public function importAll(Request $request): RedirectResponse
    {
        $stats = $this->importer->importPending(actorId: auth('admin')->id(), account: $this->pageOf($request)->of(ProviderCode::M5azn));
        SafeToast::success(translate('import_finished'), sideBySide(collect([
            'products_imported' => $stats['imported'],
            'products_updated' => $stats['updated'],
            'products_that_need_a_review' => $stats['needs_review'],
            'products_that_were_not_accepted' => $stats['blocked'],
        ])->map(fn (int $count, string $words): string => translate($words) . ' ' . $count)->all()));

        return back();
    }

    private function pageOf(Request $request): AccountOfThePage
    {
        return AccountOfThePage::in($request) ?? abort(404);
    }

    /** @return Builder<ProviderCatalogItem> what this account supplies */
    private function itemsOf(AccountOfThePage $page): Builder
    {
        return RowsOfAnAccount::narrow(ProviderCatalogItem::where('provider', ProviderCode::M5azn->value), $page->country);
    }

    /** @return Builder<ProviderProductMapping> our products this account supplies */
    private function mappingsOf(AccountOfThePage $page): Builder
    {
        return RowsOfAnAccount::narrow(ProviderProductMapping::where('provider', ProviderCode::M5azn->value), $page->country);
    }

    /** What a product sells for, in the money this account is billed in; nothing where the product is priced in another market's. */
    private function sellingPrice(object $product, ProviderConfig $account): ?float
    {
        return PricesOfAnAccount::of(currency: $this->currency, account: $account, market: ProductsOfAnAccount::marketOf($product))->fromStored($product->unit_price);
    }

    /**
     * The cost and price changes this account reported. A change is filed under the product's mapping, which is what says whose it is; one
     * whose mapping has gone since is the platform-wide account's, as every change was while there was one account.
     *
     * @return Collection<int, ProviderPriceChange>
     */
    private function priceChangesOf(AccountOfThePage $page, ProviderConfig $account): Collection
    {
        return ProviderPriceChange::where('provider', ProviderCode::M5azn->value)
            ->unless($account->servesEveryShop(), fn (Builder $changes) => $changes->where(fn (Builder $own) => $own
                ->whereIn('mapping_id', $this->mappingsOf($page)->select('id'))
                ->when($page->isPlatformWide(), static fn (Builder $platformWide) => $platformWide->orWhereNull('mapping_id'))))
            ->latest('id')->limit(25)->get();
    }

    private function report(ImportResult $result): void
    {
        match (true) {
            $result->succeeded() => ToastMagic::success(translate($result->outcome === ImportResult::IMPORTED ? 'product_imported' : 'product_updated')),
            $result->outcome === ImportResult::NEEDS_REVIEW => SafeToast::warning(translate('import_needs_review'), $result->reason),
            default => SafeToast::error(translate('import_blocked'), $result->reason),
        };
    }
}
