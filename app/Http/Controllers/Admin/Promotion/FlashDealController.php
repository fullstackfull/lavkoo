<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\FlashDealProductRepositoryInterface;
use App\Contracts\Repositories\FlashDealRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\SeoMetaInfoRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Http\Requests\Admin\FlashDealAddRequest;
use App\Http\Requests\Admin\FlashDealUpdateRequest;
use App\Http\Requests\Admin\ProductIDRequest;
use App\Services\Deals\DealCalendar;
use App\Services\Deals\DealsByTheirDays;
use App\Services\FlashDealService;
use App\Services\SeoMetaInfoService;
use App\Services\Storefront\FlashDealMarkets;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class FlashDealController extends BaseController
{
    /**
     * @param ProductRepositoryInterface $productRepo
     * @param FlashDealProductRepositoryInterface $flashDealProductRepo
     * @param FlashDealRepositoryInterface $flashDealRepo
     * @param TranslationRepositoryInterface $translationRepo
     * @param BusinessSettingRepositoryInterface $businessSettingRepo
     * @param SeoMetaInfoService $seoMetaInfoService
     * @param SeoMetaInfoRepositoryInterface $seoMetaInfoRepo
     * @param FlashDealMarkets $markets
     */
    public function __construct(
        private readonly ProductRepositoryInterface          $productRepo,
        private readonly FlashDealProductRepositoryInterface $flashDealProductRepo,
        private readonly FlashDealRepositoryInterface        $flashDealRepo,
        private readonly TranslationRepositoryInterface      $translationRepo,
        private readonly BusinessSettingRepositoryInterface  $businessSettingRepo,
        private readonly SeoMetaInfoService                  $seoMetaInfoService,
        private readonly SeoMetaInfoRepositoryInterface      $seoMetaInfoRepo,
        private readonly FlashDealMarkets                    $markets,
    )
    {
        // Slice 4 of the staff country scopes (GCC-14c): a restricted employee reaches only the products of their own countries
        // on these screens -- the pickers, the lists, the counters and every write that names a product -- and changes only a deal whose
        // every market is one of theirs (a:234). Inert while the switch is off.
        $this->middleware(ScopePromotionsToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $flashDeals = $this->flashDealRepo->getListWithRelations(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['deal_type' => 'flash_deal', ...(requestString('days') !== '' ? ['days' => requestString('days')] : [])],
            withCount: ['products' => 'products'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $flashDealPriority = json_decode($this->businessSettingRepo->getFirstWhere(params: ['type' => 'flash_deal_priority'])['value'] ?? '');
        $running = DealsByTheirDays::running(kind: 'flash_deal');
        $flashDeals->loadMissing('storage');
        $markets = $this->markets->forTheList(promotions: $flashDeals->getCollection()->concat($running));

        return view('admin-views.deal.flash-index', compact('flashDeals', 'flashDealPriority') + [
            'promotionMarkets' => $markets,
            'howMany' => DealsByTheirDays::count(kind: 'flash_deal'),
            'runningDeals' => $markets->listedFor(promotions: $running->loadMissing('storage')),
            'nextDeal' => DealsByTheirDays::next(kind: 'flash_deal'),
            'calendar' => DealCalendar::of(deals: $flashDeals->getCollection()),
        ]);
    }

    public function getAddView(Request $request): View
    {
        $language = webConfigList(name: 'pnc_language');
        $defaultLanguage = $language[0] ?? getDefaultLanguage();
        return view('admin-views.deal.flash-add', compact('language', 'defaultLanguage') + ['promotionMarkets' => $this->markets]);
    }

    public function add(FlashDealAddRequest $request, FlashDealService $flashDealService): RedirectResponse
    {
        if (!$this->markets->mayCreate()) {
            ToastMagic::error(translate('your_countries_grant_no_market_to_run_a_promotion_in') . '!');
            return back();
        }

        $dataArray = $flashDealService->getAddData(request: $request);
        $savedFlashDeal = $this->flashDealRepo->add(data: $dataArray);
        $this->markets->apply($savedFlashDeal, $this->markets->accepted($request->input(FlashDealMarkets::FIELD)));
        $this->translationRepo->add(request: $request, model: 'App\Models\FlashDeal', id: $savedFlashDeal->id);

        $seoMetaData = $this->seoMetaInfoService->getModelSEOData(request: $request, seoMetaInfo: $savedFlashDeal?->seo, type: 'App\Models\FlashDeal', modelId: $savedFlashDeal->id, action: 'add');
        $this->seoMetaInfoRepo->add(data: $seoMetaData);

        ToastMagic::success(translate('deal_added_successfully'));

        if ($request['deal_type'] == 'flash_deal') {
            return redirect()->route('admin.deal.flash');
        }
        return redirect()->route('admin.deal.feature');
    }

    public function getUpdateView($deal_id): View
    {
        $language = webConfigList(name: 'pnc_language');
        $defaultLanguage = $language[0] ?? getDefaultLanguage();
        $deal = $this->flashDealRepo->getFirstWhereWithoutGlobalScope(params: ['id' => $deal_id], relations: ['translations', 'seo']);
        abort_if(boolean: is_null($deal), code: 404);
        return view('admin-views.deal.flash-update', compact('language', 'defaultLanguage', 'deal') + ['promotionMarkets' => $this->markets]);
    }

    public function update(FlashDealUpdateRequest $request, $deal_id, FlashDealService $flashDealService): RedirectResponse
    {
        $deal = $this->flashDealRepo->getFirstWhere(params: ['id' => $deal_id], relations: ['seo']);
        $markets = $this->markets->chosenIn($request);

        if ($markets !== null && !$this->markets->mayRunIn(promotion: $deal, markets: $markets)) {
            ToastMagic::error(translate('this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with') . '!');
            return back();
        }

        $dataArray = $flashDealService->getUpdateData(request: $request, data: $deal);
        // The deal of the address and no other: a second id in the form is not the row this request was judged by.
        $this->flashDealRepo->update(id: $deal['id'], data: $dataArray);
        $this->translationRepo->update(request: $request, model: 'App\Models\FlashDeal', id: $deal['id']);

        if ($markets !== null) {
            $this->markets->runIn(promotion: $deal, markets: $markets);
        }

        $seoMetaData = $this->seoMetaInfoService->getModelSEOData(request: $request, seoMetaInfo: $deal?->seo, type: 'App\Models\FlashDeal', modelId: $deal->id, action: 'update');
        $this->seoMetaInfoRepo->updateOrInsert(params: ['seoable_type' => 'App\Models\FlashDeal', 'seoable_id' => $deal['id']], data: $seoMetaData);

        if ($request['deal_type'] == 'feature_deal') {
            ToastMagic::success(translate('feature_deal_updated_successfully'));
        } else {
            ToastMagic::success(translate('deal_updated_successfully'));
            return redirect()->route('admin.deal.flash');
        }
        return back();
    }

    public function updateStatus(Request $request): RedirectResponse
    {
        $deal = $this->flashDealRepo->getFirstWhere(params: ['id' => $request['id']]);

        if (!$deal) {
            ToastMagic::error(translate('data_not_found') . '!');
        } elseif (!$this->markets->switchTo(promotion: $deal, isLive: $request->get('status', 0) == 1)) {
            ToastMagic::error(translate('this_would_switch_off_a_live_promotion_that_also_runs_in_a_market_you_do_not_work_with') . '!');
        } else {
            ToastMagic::success(translate('Flash_deal_status_updated!'));
        }

        return redirect()->route('admin.deal.flash');
    }

    public function getAddProductView($deal_id): View
    {
        $deal = $this->flashDealRepo->getFirstWhere(params: ['id' => $deal_id], relations: ['products.product']);
        abort_if(boolean: is_null($deal), code: 404);
        $marketsOfTheDeal = ProductCountry::isTracked() ? $this->markets->of($deal) : [];
        $products = $this->productRepo->getListWithScope(
            scope: "active",
            whereIn: $marketsOfTheDeal === [] ? [] : [StorefrontCatalog::COLUMN => $marketsOfTheDeal],
            relations: ['brand', 'category', 'seller.shop'],
            dataLimit: 20);

        $flashDealProducts = $this->flashDealProductRepo
            ->getListWhere(filters: ['flash_deal_id' => $deal_id], dataLimit: 'all')
            ->pluck('product_id')->toArray();

        $dealProducts = $this->productRepo->getListWithScope(
            orderBy: ['id' => 'desc'],
            scope: "active",
            whereIn: ['id' => $flashDealProducts],
            relations: ['brand', 'category', 'seller.shop'],
            dataLimit: PagedList::sizeOrTheShopsDefault());

        if (!empty($deal_id)) {
            $assignedProductIds = $this->flashDealProductRepo->getListWhere(filters: ['flash_deal_id' => $deal_id])->pluck('product_id')->toArray();
            $productsNotInDeal = $products->filter(function ($product) use ($assignedProductIds) {
                return !in_array($product->id, $assignedProductIds);
            });
            $products = $productsNotInDeal;
        }
        return view('admin-views.deal.add-product', compact('deal', 'products', 'dealProducts', 'deal_id'));
    }

    public function addProduct(ProductIDRequest $request, $deal_id, FlashDealService $flashDealService): RedirectResponse
    {
        foreach ($request['product_id'] as $key => $productId) {
            $flashDealProducts = $this->flashDealProductRepo->getFirstWhere(params: ['flash_deal_id' => $deal_id, 'product_id' => $productId]);
            if (!$flashDealProducts) {
                $dataArray = $flashDealService->getAddProduct(request: $request, productId: $productId, id: $deal_id);
                $this->flashDealProductRepo->add(data: $dataArray);
            }
        }
        cacheRemoveByType(type: 'products');
        ToastMagic::success(translate('product_added_successfully'));
        return back();
    }

    public function delete(Request $request): JsonResponse
    {
        $this->flashDealProductRepo->delete(params: [
            'product_id' => $request['id'],
            ...($request->filled('deal_id') ? ['flash_deal_id' => $request['deal_id']] : []),
        ]);
        return response()->json(['message' => translate('product_removed_successfully')], 200);
    }

    public function search(Request $request): JsonResponse
    {
        $products = $this->productRepo->getListWithScope(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            scope: "active",
            relations: ['brand', 'category', 'seller.shop'],
            dataLimit: 'all');
        return response()->json([
            'result' => view('admin-views.partials._search-product', compact('products'))->render(),
        ]);
    }


}
