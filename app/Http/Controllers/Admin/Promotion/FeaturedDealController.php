<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\FlashDealRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Services\Deals\DealsByTheirDays;
use App\Services\Storefront\FlashDealMarkets;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class FeaturedDealController extends BaseController
{
    /**
     * @param FlashDealRepositoryInterface $flashDealRepo
     * @param BusinessSettingRepositoryInterface $businessSettingRepo
     * @param FlashDealMarkets $markets
     */
    public function __construct(
        private readonly FlashDealRepositoryInterface       $flashDealRepo,
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
        private readonly FlashDealMarkets                   $markets,
    )
    {
        // Slice 4 of the staff country scopes (GCC-14c): a featured deal is a row of the flash deals' table, so a restricted employee changes
        // only one whose every market is one of theirs (a:234), as on the flash deals' own screens. Inert while the switch is off.
        $this->middleware(ScopePromotionsToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $flashDeals = $this->flashDealRepo->getListWithRelations(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['deal_type' => 'feature_deal', ...(requestString('days') !== '' ? ['days' => requestString('days')] : [])],
            withCount: ['products' => 'products'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $featureDealPriority = json_decode($this->businessSettingRepo->getFirstWhere(params: ['type' => 'feature_deal_priority'])['value'] ?? '');
        $flashDeals->loadMissing('storage');

        return view('admin-views.deal.feature-index', compact('flashDeals', 'featureDealPriority') + [
            'promotionMarkets' => $this->markets->forTheList(promotions: $flashDeals->getCollection()),
            'howMany' => DealsByTheirDays::count(kind: 'feature_deal'),
            'shelves' => DealsByTheirDays::withWhatStandsInThem(deals: $flashDeals->getCollection(), products: 9),
        ]);
    }

    public function getAddView(Request $request): View
    {
        $language = webConfigList(name: 'pnc_language');
        $defaultLanguage = $language[0] ?? getDefaultLanguage();
        return view('admin-views.deal.feature-add', compact('language', 'defaultLanguage') + ['promotionMarkets' => $this->markets]);
    }

    public function getUpdateView($deal_id): View
    {
        $language = webConfigList(name: 'pnc_language');
        $defaultLanguage = $language[0] ?? getDefaultLanguage();
        $deal = $this->flashDealRepo->getFirstWhereWithoutGlobalScope(params: ['id' => $deal_id], relations: ['seo']);
        abort_if(boolean: is_null($deal), code: 404);
        DealsByTheirDays::withWhatStandsInThem(deals: $deal->newCollection([$deal]), products: 9);

        return view('admin-views.deal.feature-update', compact('language', 'defaultLanguage', 'deal') + ['promotionMarkets' => $this->markets]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->flashDealRepo->update(id: $request['id'], data: ['featured' => $request['featured']]);
        cacheRemoveByType(type: 'products');
        return response()->json([
            'success' => 1,
        ], 200);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $deal = $this->flashDealRepo->getFirstWhere(params: ['id' => $request['id']]);

        if (!$deal) {
            return response()->json(['status' => false, 'message' => translate('data_not_found')]);
        }

        if (!$this->markets->switchTo(promotion: $deal, isLive: $request->get('status', 0) == 1)) {
            return response()->json([
                'status' => false,
                'message' => translate('this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with'),
            ]);
        }

        cacheRemoveByType(type: 'products');
        return response()->json([
            'success' => 1,
            'message' => translate('Feature_deal_status_updated!')
        ], 200);
    }
}
