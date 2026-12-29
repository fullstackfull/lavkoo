<?php

namespace App\Http\Controllers\Admin\Fulfillment;

use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Services\Fulfillment\Support\SafeToast;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\ProviderCode;
use App\Http\Controllers\Controller;
use App\Models\AddressCity;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Models\ProviderFulfillment;
use App\Models\ProviderProductMapping;
use App\Services\Address\AddressCatalog;
use App\Services\Fulfillment\AccountOfThePage;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProductProviderAssignmentService;
use App\Services\Fulfillment\Providers\TorodPoint\TorodCityResolver;
use App\Services\Fulfillment\Providers\TorodPoint\TorodPointAdapter;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Fulfillment\ProviderCityReview;
use App\Services\Fulfillment\ProviderMappingService;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProductsOfAnAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Staff\StaffCountryScope;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Fulfillment\ProviderStorefrontCountry;

/**
 * Torod Point: matching our products to the warehouse's, and our cities to its cities, explicitly.
 *
 * Nothing here links a product by itself. A warehouse item is shown with the store products that LOOK like
 * it and the reasons why; a person picks one and approves it. Approving a mapping does not assign the
 * product to Torod Point — that is a separate, explicit box — and a matching SKU or barcode never changes
 * who fulfils a product.
 *
 * Cities are matched the same way: Torod's candidates for each of our cities are shown side by side and a person approves
 * one. The only city approved without a person is one whose name is the only exact match in a list read completely.
 *
 * The page is about ONE account's warehouse and city list, the one its address names ({@see AccountOfThePage}). A warehouse item, a mapping or a
 * city that belongs to another account is not on it, and naming one is answered as for something that is not there.
 */
class TorodMatchingController extends Controller
{
    public function __construct(
        private readonly ProviderMappingService $mappings,
        private readonly ProductProviderAssignmentService $assignments,
        private readonly TorodCityResolver $cities,
        private readonly TorodPointAdapter $adapter,
        private readonly ProviderCityMappingService $cityMappings,
        private readonly ProviderCityReview $cityReview,
        private readonly StaffCountryScope $staffScope,
    ) {
        // Slice 6 of the staff country scopes (GCC-14c): an account's warehouse holds the goods of the country the account is of and delivers to
        // its cities, so matching either belongs to that country, and the platform-wide account's to nobody who works with some countries only.
        // Inert while the switch is off.
        $this->middleware(ScopeIntegrationsToStaffCountries::class);
    }

    public function index(Request $request): View
    {
        $provider = ProviderCode::TorodPoint;
        $page = $this->pageOf($request);
        $config = $page->configOf($provider);
        $status = (string) $request->query('status', 'unmatched');
        $mappedIds = $this->mappingsOf($page)->where('status', 'approved')->pluck('external_id');

        $items = $this->itemsOf($page)
            ->when($status === 'unmatched', static fn ($query) => $query->whereNotIn('external_id', $mappedIds))
            ->when($status === 'matched', static fn ($query) => $query->whereIn('external_id', $mappedIds))
            ->when($request->filled('q'), static fn ($query) => $query->where(static fn ($inner) => $inner
                ->where('name', 'like', '%' . $request->query('q') . '%')->orWhere('sku', 'like', '%' . $request->query('q') . '%')->orWhere('barcode', 'like', '%' . $request->query('q') . '%')))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $rows = $items->getCollection()->map(fn (ProviderCatalogItem $item): array => [
            'item' => $item,
            'matched' => $mappedIds->contains($item->external_id),
            'suggestions' => $mappedIds->contains($item->external_id)
                ? []
                : $this->mappings->suggestionsFor($item, echoedExternalId: isset($item->payload['externalId']) ? (string) $item->payload['externalId'] : null, account: $config),
        ]);

        $mapped = $this->mappingsOf($page)->latest('id')->limit(50)->get();
        $products = DB::table('products')->whereIn('id', $mapped->pluck('product_id'))->get(['id', 'name', 'code', 'fulfillment_provider'])->keyBy('id');
        $cityReview = $this->cityMappings->available() ? $this->cityReview->overview($provider->value, $config) : null;

        return view('admin-views.fulfillment.torod-matching', [
            'page' => $page,
            'accountChoices' => AccountOfThePage::choices(withThePlatformWideOne: !$this->staffScope->restricts()),
            'rows' => $rows,
            'paginator' => $items,
            'status' => $status,
            'mapped' => $mapped,
            'products' => $products,
            'cityReview' => $cityReview,
            'unmappedCities' => $cityReview === null ? $this->unmappedCities($config) : array_column($cityReview['typed'], 'text'),
            'config' => $config,
            'counts' => ['staged' => $this->itemsOf($page)->count(), 'tied' => $this->itemsOf($page)->whereIn('external_id', $mappedIds)->count()],
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'catalog_item_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'variant_key' => ['nullable', 'string', 'max:191'],
            'assign_to_provider' => ['nullable', 'boolean'],
        ]);
        $page = $this->pageOf($request);
        $item = $this->itemsOf($page)->findOrFail($data['catalog_item_id']);

        try {
            $this->mappings->approve(
                provider: ProviderCode::TorodPoint,
                productId: (int) $data['product_id'],
                variantKey: (string) ($data['variant_key'] ?? ''),
                externalId: $item->external_id,
                externalSku: $item->sku,
                externalBarcode: $item->barcode,
                externalName: $item->name,
                approvedBy: auth('admin')->id(),
                account: $page->configOf(ProviderCode::TorodPoint),
            );
        } catch (InvalidArgumentException $exception) {
            SafeToast::error('', $exception->getMessage());

            return back();
        }

        $item->forceFill(['status' => ProviderCatalogItem::STATUS_IMPORTED, 'product_id' => (int) $data['product_id']])->save();
        ToastMagic::success(translate('mapping_approved'));

        if ($request->boolean('assign_to_provider')) {
            $result = $this->assignments->assign((int) $data['product_id'], ProviderCode::TorodPoint->value, 'admin', auth('admin')->id(), 'matched_to_warehouse_product');
            $result->ok ? ToastMagic::success(translate('product_assigned_to_provider')) : SafeToast::warning('', $result->message());
        }

        return back();
    }

    public function retire(Request $request, int $mapping): RedirectResponse
    {
        $this->mustBeOnThePage(page: $this->pageOf($request), mappingId: $mapping);

        try {
            $this->mappings->retire($mapping);
            ToastMagic::success(translate('mapping_retired'));
        } catch (InvalidArgumentException $exception) {
            SafeToast::error('', $exception->getMessage());
        }

        return back();
    }

    /** What an administrator is told about a refused decision: a city decision names its message by key, anything else says it itself. */
    private function refusal(InvalidArgumentException $exception): string
    {
        return $exception instanceof CityMappingRefusedException ? translate($exception->translationKey) : $exception->getMessage();
    }

    public function stock(Request $request): RedirectResponse
    {
        $data = $request->validate(['mapping_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:0', 'max:100000000']]);
        $this->mustBeOnThePage(page: $this->pageOf($request), mappingId: (int) $data['mapping_id']);
        if (!$this->mappings->setManualStock((int) $data['mapping_id'], (int) $data['quantity'])) {
            SafeToast::warning('', translate('stock_is_set_by_the_warehouse_sync'));

            return back();
        }

        ToastMagic::success(translate('manual_stock_saved'));

        return back();
    }

    public function alias(Request $request): RedirectResponse
    {
        $data = $request->validate(['alias' => ['required', 'string', 'max:191'], 'external_city_id' => ['required', 'string', 'max:32']]);
        try {
            $this->citiesOf($request)->addAlias($data['alias'], $data['external_city_id'], auth('admin')->id());
            ToastMagic::success(translate('city_alias_saved'));
        } catch (InvalidArgumentException $exception) {
            SafeToast::error('', $this->refusal($exception));
        }

        return back();
    }

    /** GET …/cities?q= — search the cached city list (for the alias form and the manual match). */
    public function citySearch(Request $request): JsonResponse
    {
        return response()->json($this->citiesOf($request)->search((string) $request->query('q'))->map(static fn (ProviderCity $city): array => [
            'id' => $city->external_id,
            'name' => trim(($city->name_ar ?? '') . ' / ' . ($city->name_en ?? ''), ' /'),
            'region_id' => $city->region_external_id,
            'region' => trim(($city->region_name_ar ?? '') . ' / ' . ($city->region_name_en ?? ''), ' /'),
            'prefix' => $city->prefix,
            'selected' => $city->is_selected,
        ])->values());
    }

    /** GET …/cities/internal-search?q= — our own cities, with their region, for the manual match. */
    public function internalCitySearch(Request $request, AddressCatalog $catalog): JsonResponse
    {
        $this->requireCityMatching();
        $page = $this->pageOf($request);
        $account = $page->configOf(ProviderCode::TorodPoint);
        $cities = $catalog->searchCities(query: (string) $request->query('q'), limit: 20, country: $page->isPlatformWide() ? null : $page->country)
            ->load('region')
            ->filter(static fn (AddressCity $city): bool => self::isLookedUpUnder($account, $city));

        return response()->json($cities->map(static fn (AddressCity $city): array => [
            'id' => $city->id, 'name_ar' => $city->name_ar, 'name_en' => $city->name_en,
            'region' => trim(($city->region?->name_ar ?? '') . ' / ' . ($city->region?->name_en ?? ''), ' /'),
        ])->values());
    }

    public function approveCity(Request $request): RedirectResponse
    {
        $this->requireCityMatching();
        $data = $request->validate([
            'address_city_id' => ['required', 'integer', 'min:1'],
            'external_city_id' => ['required', 'string', 'max:32'],
            'replacing' => ['nullable', 'integer', 'min:1'],
        ]);
        $this->mustBeACityOfThePage(request: $request, cityId: (int) $data['address_city_id']);
        $admin = auth('admin')->user();

        try {
            $this->cityMappings->approve(
                provider: ProviderCode::TorodPoint->value,
                cityId: (int) $data['address_city_id'],
                externalCityId: $data['external_city_id'],
                adminId: $admin?->getKey(),
                adminName: $admin?->name,
                replacing: isset($data['replacing']) ? (int) $data['replacing'] : null,
            );
        } catch (InvalidArgumentException $exception) {
            SafeToast::error('', $this->refusal($exception));

            return back();
        }

        ToastMagic::success(translate('city_match_approved'));

        return back();
    }

    public function rejectCity(Request $request): RedirectResponse
    {
        $this->requireCityMatching();
        $data = $request->validate(['address_city_id' => ['required', 'integer', 'min:1'], 'external_city_id' => ['required', 'string', 'max:32']]);
        $this->mustBeACityOfThePage(request: $request, cityId: (int) $data['address_city_id']);
        $admin = auth('admin')->user();

        try {
            $this->cityMappings->reject(
                provider: ProviderCode::TorodPoint->value,
                cityId: (int) $data['address_city_id'],
                externalCityId: $data['external_city_id'],
                adminId: $admin?->getKey(),
                adminName: $admin?->name,
            );
        } catch (InvalidArgumentException $exception) {
            SafeToast::error('', $this->refusal($exception));

            return back();
        }

        ToastMagic::success(translate('city_candidate_rejected'));

        return back();
    }

    public function retireCity(Request $request, int $mapping): RedirectResponse
    {
        $this->requireCityMatching();
        $this->mustBeACityOfThePage(request: $request, cityId: (int) ProviderCityMapping::query()->whereKey($mapping)->value('address_city_id'));
        $admin = auth('admin')->user();

        try {
            $this->cityMappings->retire(provider: ProviderCode::TorodPoint->value, mappingId: $mapping, adminId: $admin?->getKey(), adminName: $admin?->name);
        } catch (InvalidArgumentException $exception) {
            SafeToast::error('', $this->refusal($exception));

            return back();
        }

        ToastMagic::success(translate('mapping_retired'));

        return back();
    }

    /** POST …/cities/discover — ask Torod Point for the cities named like one of ours (a read), and propose the exact ones. */
    public function discoverCity(Request $request): RedirectResponse
    {
        $this->requireCityMatching();
        $city = AddressCity::query()->with('region')->findOrFail($request->validate(['address_city_id' => ['required', 'integer', 'min:1']])['address_city_id']);
        $this->mustBeACityOfThePage(request: $request, cityId: $city->id);

        try {
            $result = $this->adapterOf($request)->discoverCities($city);
        } catch (ProviderUnavailableException $exception) {
            SafeToast::warning('', $exception->getMessage());

            return back();
        }

        $result['ok']
            ? SafeToast::success(translate('city_discovery_done'), sprintf('%d / %d / %d', $result['found'], count($result['matches']), $result['proposed']))
            : SafeToast::error(translate('city_discovery_failed'), $result['error']);

        return back();
    }

    /** GET …/products?q= — store products for the matching selector. */
    public function productSearch(Request $request): JsonResponse
    {
        $term = (string) $request->query('q');
        $page = $this->pageOf($request);
        $codeScope = app(ProductCodeScope::class);
        $providerCountry = app(ProviderStorefrontCountry::class);
        if ($providerCountry->servesNoCatalogueOfOurs(ProviderCode::TorodPoint->value, $page->country)) {
            return response()->json([]);
        }
        $products = $codeScope->restrictToCountry(query: DB::table('products'), country: $providerCountry->of(ProviderCode::TorodPoint->value, $page->country));
        ProductsOfAnAccount::narrow($products, $page->configOf(ProviderCode::TorodPoint));

        return response()->json($products->where('added_by', 'admin')->where('product_type', 'physical')
            ->where(static fn ($query) => $query->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%")->orWhere('barcode', 'like', "%{$term}%"))
            ->limit(20)->get(['id', 'name', 'code', 'barcode', 'fulfillment_provider']));
    }

    public function push(Request $request): RedirectResponse
    {
        $ids = array_map('intval', (array) $request->validate(['product_ids' => ['required', 'array', 'min:1', 'max:100'], 'product_ids.*' => ['integer']])['product_ids']);

        try {
            $result = $this->adapterOf($request)->pushProducts($ids, auth('admin')->id());
        } catch (ProviderUnavailableException $exception) {
            SafeToast::warning('', $exception->getMessage());

            return back();
        }

        if (!$result['ok']) {
            SafeToast::error('', (string) ($result['error'] ?? translate('push_failed')));
        } elseif ($result['dry_run'] ?? false) {
            SafeToast::info(translate('push_dry_run_nothing_sent'), (string) count($result['preview'] ?? []));
        } else {
            SafeToast::success(translate('products_pushed'), (string) ($result['pushed'] ?? 0));
        }

        return back();
    }

    private function pageOf(Request $request): AccountOfThePage
    {
        return AccountOfThePage::in($request) ?? abort(404);
    }

    private function adapterOf(Request $request): TorodPointAdapter
    {
        return $this->adapter->forAccount($this->pageOf($request)->of(ProviderCode::TorodPoint));
    }

    private function citiesOf(Request $request): TorodCityResolver
    {
        return $this->cities->forAccount($this->pageOf($request)->of(ProviderCode::TorodPoint));
    }

    /** @return Builder<ProviderCatalogItem> what the warehouse of this account lists */
    private function itemsOf(AccountOfThePage $page): Builder
    {
        return RowsOfAnAccount::narrow(ProviderCatalogItem::where('provider', ProviderCode::TorodPoint->value), $page->country);
    }

    /** @return Builder<ProviderProductMapping> which of our products are linked to it */
    private function mappingsOf(AccountOfThePage $page): Builder
    {
        return RowsOfAnAccount::narrow(ProviderProductMapping::where('provider', ProviderCode::TorodPoint->value), $page->country);
    }

    private function mustBeOnThePage(AccountOfThePage $page, int $mappingId): void
    {
        RowsOfAnAccount::narrow(ProviderProductMapping::query(), $page->country)->findOrFail($mappingId);
    }

    /** A city of ours is matched on the page of the account whose list it is looked up in. A city that does not exist is left to the service to answer. */
    private function mustBeACityOfThePage(Request $request, int $cityId): void
    {
        $city = AddressCity::query()->with('region')->find($cityId);

        abort_if($city !== null && !self::isLookedUpUnder($this->pageOf($request)->configOf(ProviderCode::TorodPoint), $city), 404);
    }

    /** A region that names no country is the platform-wide account's, whose list its cities have always been looked up in. */
    private static function isLookedUpUnder(ProviderConfig $account, AddressCity $city): bool
    {
        return $account->servesTheShopOf((string) ProviderCityMappingService::countryOfCity($city));
    }

    /** Until the address and mapping migrations have run, the city actions do not exist. */
    private function requireCityMatching(): void
    {
        abort_unless($this->cityMappings->available(), 404);
    }

    /** @return list<string> city strings our checkout produced that no Torod Point city matched (held fulfillments) */
    private function unmappedCities(ProviderConfig $account): array
    {
        return ShipmentAccounts::narrow(ProviderFulfillment::where('provider', ProviderCode::TorodPoint->value), $account->account())
            ->where('status', FulfillmentStatus::Held->value)->where('hold_reason', HoldReason::CITY_UNMAPPED)
            ->whereNotNull('last_error_message')->distinct()->pluck('last_error_message')->all();
    }
}
