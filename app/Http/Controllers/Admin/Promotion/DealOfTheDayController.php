<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Contracts\Repositories\DealOfTheDayRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Http\Requests\Admin\ProductIDRequest;
use App\Models\DealOfTheDay;
use App\Services\DealOfTheDayService;
use App\Services\Deals\NichesOfTheDay;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DealOfTheDayController extends BaseController
{
    /**
     * @param ProductRepositoryInterface $productRepo
     * @param TranslationRepositoryInterface $translationRepo
     * @param DealOfTheDayRepositoryInterface $dealOfTheDayRepo
     */
    public function __construct(
        private readonly ProductRepositoryInterface          $productRepo,
        private readonly TranslationRepositoryInterface      $translationRepo,
        private readonly DealOfTheDayRepositoryInterface     $dealOfTheDayRepo,
        private readonly InventoryLocationMarket             $productMarket,
    )
    {
        // Slice 4 of the staff country scopes (GCC-14c): a restricted employee reaches only the products of their own countries
        // on these screens -- the pickers, the lists, the counters and every write that names a product. Inert while the switch is off.
        $this->middleware(ScopePromotionsToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $products = $this->productRepo->getListWithScope(
            scope: "active",
            relations: ['brand','category','seller.shop'],
            dataLimit: 20,
        );

        $deals = $this->dealOfTheDayRepo->getListWhere(
            orderBy: ['id'=>'desc'],
            searchValue: requestString('searchValue') ?: null,
            relations: ['product'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $niches = app(NichesOfTheDay::class);
        $niches->readTheMarketsOf(deals: $deals);

        return view('admin-views.deal.day-index', compact('deals', 'products', 'niches'));
    }

    public function add(ProductIDRequest $request, DealOfTheDayService $dealOfTheDayService): RedirectResponse
    {
        $product = $this->productRepo->getFirstWhere(params: ['id'=>$request['product_id']]);
        if (!$product) {
            ToastMagic::error(translate('product_not_found'));

            return back();
        }
        $dataArray = $dealOfTheDayService->getAddData(request:$request, product:$product);
        $deal = $this->dealOfTheDayRepo->add(data:$dataArray);
        $this->translationRepo->add(request:$request, model:'App\Models\DealOfTheDay', id:$deal->id);
        $this->onlyLiveOneOfItsMarket(deal: $deal);
        ToastMagic::success(translate('deal_added_successfully'));
        return back();
    }

    public function getUpdateView($deal_id): View
    {
        $deal = $this->dealOfTheDayRepo->getFirstWhereWithoutGlobalScope(params: ['id' => $deal_id], relations: ['product']);
        abort_if(boolean: is_null($deal), code: 404);
        $products = $this->productRepo->getListWithScope(
            orderBy: ['id'=>'desc'],
            scope: "active",
            relations: ['brand','category','seller.shop'],
            dataLimit: 20,
        );
        return view('admin-views.deal.day-update', compact('deal', 'products'));
    }

    public function update(Request $request, $deal_id, DealOfTheDayService $dealOfTheDayService): RedirectResponse
    {
        $product = $this->productRepo->getFirstWhere(params: ['id'=>$request['product_id']]);
        if (!$product) {
            ToastMagic::error(translate('product_not_found'));

            return back();
        }
        $dataArray = $dealOfTheDayService->getUpdateData(request:$request, product: $product);
        $this->dealOfTheDayRepo->update(id:$deal_id, data:$dataArray);
        $this->translationRepo->update(request:$request, model:'App\Models\DealOfTheDay', id:$deal_id);
        ToastMagic::success(translate('deal_updated_successfully'));
        return redirect()->route('admin.deal.day');
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $this->dealOfTheDayRepo->update(id:$request['id'],data: ['status' => $request->get('status', 0)]);
        $deal = $this->dealOfTheDayRepo->getFirstWhere(params: ['id' => $request['id']]);
        if ($deal?->status) {
            $this->onlyLiveOneOfItsMarket(deal: $deal);
        }
        return response()->json([
            'success' => 1,
            'message' => translate('Deal_of_the_day_status_updated'),
        ], 200);
    }


    public function delete(Request $request): JsonResponse
    {
        $this->dealOfTheDayRepo->delete(params:['id'=>$request['id']]);
        return response()->json(['message'=>translate('Delete_successfully')], 200);
    }

    /** A shop shows one deal of the day, so the others of its market are switched off beside this one and those of other markets are left. */
    private function onlyLiveOneOfItsMarket(DealOfTheDay $deal): void
    {
        $market = $this->productMarket->marketOfProduct(productId: $deal->product_id);

        $this->dealOfTheDayRepo->getList(dataLimit: 'all')
            ->filter(fn (DealOfTheDay $other): bool => $other->status && !$other->is($deal)
                && $this->productMarket->marketOfProduct(productId: $other->product_id) === $market)
            ->each(fn (DealOfTheDay $other): bool => $this->dealOfTheDayRepo->update(id: $other->id, data: ['status' => 0]));
    }

}
