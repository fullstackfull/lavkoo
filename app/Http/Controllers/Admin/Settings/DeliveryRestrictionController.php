<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\DeliveryCountryCodeRepositoryInterface;
use App\Contracts\Repositories\DeliveryZipCodeRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Admin\DeliveryRestriction;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\DeliveryCountryCodeAddRequest;
use App\Http\Requests\Admin\DeliveryZipCodeAddRequest;
use App\Models\DeliveryCountryCode;
use App\Services\Address\AddressCountry;
use App\Services\Address\DeliveryRestrictionNotice;
use App\Services\Storefront\MarketOfASettingsRow;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;

class DeliveryRestrictionController extends BaseController
{

    public function __construct(
        private readonly BusinessSettingRepositoryInterface     $businessSettingRepo,
        private readonly DeliveryCountryCodeRepositoryInterface $deliveryCountryCodeRepo,
        private readonly DeliveryZipCodeRepositoryInterface     $deliveryZipCodeRepo,
        private readonly DeliveryRestrictionNotice              $addressNotice,
        private readonly MarketOfASettingsRow                   $markets,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $countries = AddressCountry::inTheLanguageOfThePage(countries: COUNTRIES);
        $storedCountries = $this->deliveryCountryCodeRepo->getListWhere(orderBy: ['id' => 'desc'], dataLimit: 'all');

        if (request('search_country')) {
            $searchCountry = request('search_country');
            $storedCountries = $storedCountries->filter(function ($country) use ($searchCountry, $countries) {
                foreach ($countries as $countryItem) {
                    if ($country['country_code'] == $countryItem['code'] && (stripos($countryItem['name'], $searchCountry) !== false || mb_stripos($countryItem['label'], $searchCountry) !== false)) {
                        return true;
                    }
                }
                return false;
            })->sortByDesc('id')->values();
        }

        $offset = $request['offset'];
        $currentPage = $offset ?? Paginator::resolveCurrentPage('page');
        $totalSize = $storedCountries->count();
        $paginationLimit = PagedList::sizeOrTheShopsDefault();
        $results = $storedCountries->forPage($currentPage, $paginationLimit);
        $storedCountries = new LengthAwarePaginator(items: $results, total: $totalSize, perPage: $paginationLimit, currentPage: $currentPage, options: [
            'path' => Paginator::resolveCurrentPath(),
            'appends' => $request->all(),
        ]);

        $countryRestrictionStatus = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'delivery_country_restriction']);
        $zipCodeAreaRestrictionStatus = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'delivery_zip_code_area_restriction']);
        $zipCodeFieldStatus = getWebConfig(name: 'zip_code_field_status');
        $storedCountryCode = $this->codesEveryMarketHas(storedCountries: $storedCountries->getCollection());
        $storedZip = $this->deliveryZipCodeRepo->getListWhere(orderBy: ['id' => 'desc'], searchValue: requestString('search_zip_code') ?: null, dataLimit: PagedList::sizeOrTheShopsDefault());
        return view('admin-views.business-settings.delivery-restriction', compact('countries', 'storedCountries', 'storedCountryCode', 'storedZip', 'countryRestrictionStatus', 'zipCodeAreaRestrictionStatus', 'zipCodeFieldStatus') + ['addressZipNotice' => $this->addressNotice->forPage()]);
    }

    public function add(DeliveryCountryCodeAddRequest $request): RedirectResponse
    {
        $market = $this->markets->attributesFrom(request: $request, table: 'delivery_country_codes');
        foreach ($request->input('country_code') as $code) {
            $this->deliveryCountryCodeRepo->add(data: ['country_code' => $code, 'created_at' => now()] + $market);
        }
        ToastMagic::success(translate('delivery_country_added_successfully'));
        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        $this->deliveryCountryCodeRepo->delete(params: ['id' => $request['id']]);
        ToastMagic::success(translate('delivery_country_deleted_successfully'));
        return back();
    }

    public function addZipCode(DeliveryZipCodeAddRequest $request): RedirectResponse
    {
        $zipCodes = explode(',', $request['zipcode']);
        $market = $this->markets->attributesFrom(request: $request, table: 'delivery_zip_codes');
        $existingZipCodes = $this->markets->servedIn(
            rows: $this->deliveryZipCodeRepo->getListWhere(dataLimit: 'all'),
            table: 'delivery_zip_codes',
            market: $market[MarketOfASettingsRow::FIELD] ?? null,
        )->pluck('zipcode')->toArray();
        $zipCodes = array_diff($zipCodes, $existingZipCodes);
        if (!$zipCodes) {
            ToastMagic::warning(translate('delivery_zip_code_already_exists'));
            return back();
        }
        foreach ($zipCodes as $code) {
            $this->deliveryZipCodeRepo->add(data: ['zipcode' => $code] + $market);
        }
        ToastMagic::success(translate('delivery_zip_code_added_successfully'));
        return back();
    }

    public function deleteZipCode(Request $request): RedirectResponse
    {
        $this->deliveryZipCodeRepo->delete(params: ['id' => $request['id']]);
        ToastMagic::success(translate('delivery_zip_code_deleted_successfully'));
        return back();
    }

    public function countryRestrictionStatusChange(Request $request): JsonResponse|RedirectResponse
    {
        $this->businessSettingRepo->updateOrInsert(type: 'delivery_country_restriction', value: $request->get('status', 0));
        if ($request->ajax()) {
            return response()->json([
                'message' => translate('delivery_country_restriction_status_changed_successfully'),
                'status' => true
            ]);
        }
        return back();
    }

    /**
     * Show or hide the ZIP field on customer address forms.
     *
     * Separate from the delivery restriction above: that one limits WHERE you deliver, this one
     * decides whether customers are asked for a postcode at all. Off by default — many markets
     * (Syria among them) do not use postcodes, and a mandatory empty field only blocked checkout.
     */
    public function zipcodeFieldStatusChange(Request $request): JsonResponse|RedirectResponse
    {
        $this->businessSettingRepo->updateOrInsert(type: 'zip_code_field_status', value: $request->get('status', 0));

        if ($request->ajax()) {
            return response()->json([
                'message' => translate('zip_code_field_status_changed_successfully'),
                'status' => true,
            ]);
        }

        ToastMagic::success(translate('zip_code_field_status_changed_successfully'));
        return back();
    }

    public function zipcodeRestrictionStatusChange(Request $request): JsonResponse|RedirectResponse
    {
        $this->businessSettingRepo->updateOrInsert(type: 'delivery_zip_code_area_restriction', value: $request->get('status', 0));
        if ($request->ajax()) {
            return response()->json([
                'message' => translate('delivery_zip_code_restriction_status_changed_successfully'),
                'status' => true,
            ]);
        }
        clearWebConfigCacheKeys();
        return back();
    }

    /**
     * The countries nobody can add again: a code one market already delivers to is still offered for the others.
     *
     * @param Collection<int, DeliveryCountryCode> $storedCountries
     * @return list<string>
     */
    private function codesEveryMarketHas(Collection $storedCountries): array
    {
        $markets = $this->markets->choices(table: 'delivery_country_codes');

        return $storedCountries->pluck('country_code')->unique()->filter(fn (string $code): bool => collect($markets)->every(
            fn (string $market): bool => $this->markets->servedIn(rows: $storedCountries->where('country_code', $code), table: 'delivery_country_codes', market: $market)->isNotEmpty(),
        ))->values()->all();
    }
}
