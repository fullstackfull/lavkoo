<?php

namespace App\Http\Controllers\Admin\Shipping;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\CartShippingRepositoryInterface;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Contracts\Repositories\CategoryShippingCostRepositoryInterface;
use App\Contracts\Repositories\ShippingMethodRepositoryInterface;
use App\Contracts\Repositories\ShippingTypeRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeShippingToStaffCountries;
use App\Http\Requests\Admin\ShippingMethodRequest;
use App\Models\ShippingMethod;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use App\Services\CategoryShippingCostService;
use App\Services\DeliverySyria\MethodOfTheCourier;
use App\Services\Language\WordsInOtherLanguages;
use App\Services\Markets\NewMarketShipping;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontShippingMethods;
use App\Services\ShippingMethodService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;

class ShippingMethodController extends BaseController
{
    /**
     * @param ShippingMethodRepositoryInterface $shippingMethodRepo
     * @param ShippingTypeRepositoryInterface $shippingTypeRepo
     * @param ShippingMethodService $shippingMethodService
     * @param CategoryRepositoryInterface $categoryRepo
     * @param CategoryShippingCostRepositoryInterface $categoryShippingCostRepo
     * @param CartShippingRepositoryInterface $categoryShippingRepo
     * @param CategoryShippingCostService $categoryShippingCostService
     * @param BusinessSettingRepositoryInterface $businessSettingRepo
     * @param NewMarketShipping $newMarkets
     * @param MethodOfTheCourier $courier
     * @param WordsInOtherLanguages $words
     */
    public function __construct(
        private readonly ShippingMethodRepositoryInterface       $shippingMethodRepo,
        private readonly ShippingTypeRepositoryInterface         $shippingTypeRepo,
        private readonly ShippingMethodService                   $shippingMethodService,
        private readonly CategoryRepositoryInterface             $categoryRepo,
        private readonly CategoryShippingCostRepositoryInterface $categoryShippingCostRepo,
        private readonly CartShippingRepositoryInterface         $categoryShippingRepo,
        private readonly CategoryShippingCostService             $categoryShippingCostService,
        private readonly BusinessSettingRepositoryInterface      $businessSettingRepo,
        private readonly NewMarketShipping                       $newMarkets,
        private readonly MethodOfTheCourier                      $courier,
        private readonly WordsInOtherLanguages                   $words,
    )
    {
        // A shipping method belongs to a market, so editing, switching off or deleting one is an act in that market: an employee restricted
        // to some countries may act only on their own methods (GCC-14c slice 6, StaffShippingRoutes).
        $this->middleware(ScopeShippingToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $shippingMethods = $this->shippingMethodRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('order_search') ?: null,
            filters: ['creator_type' => 'admin'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $allCategoryIds = $this->categoryRepo->getListWhere(filters: ['position' => 0], dataLimit: 'all')->pluck('id')->toArray();

        // Which categories have no cost row is a question about the WHOLE table and is asked unscoped: the listing below is narrowed to the
        // employee's countries, and asking this narrowed would call every other market's row missing and make a second one for it each time
        // an employee of another country opened the screen.
        foreach ($this->categoryShippingCostService->categoriesWithNoCostRow(categoryIds: $allCategoryIds) as $id) {
            $this->categoryShippingCostRepo->add(
                data: $this->categoryShippingCostService->getAddCategoryWiseShippingCostData(
                    addedBy: 'admin',
                    id: $id
                )
            );
        }
        $adminShipping = $this->shippingTypeRepo->getFirstWhere(
            params: ['seller_id' => 0]
        );
        $allCategoryShippingCost = $this->categoryShippingCostRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('category_search') ?: null,
            filters: ['seller_id' => 0],
            relations: ['category']
        )->filter(function ($item) use ($request) {
            return $item?->category != null;
        });
        return view('admin-views.shipping-method.index', [
            ...compact('allCategoryShippingCost', 'shippingMethods', 'adminShipping'),
            'newMarkets' => $this->newMarkets,
            'marketsToChooseFrom' => $this->newMarkets->marketsToChooseFrom(),
        ]);
    }


    /**
     * @param ShippingMethodRequest $request
     * @return RedirectResponse
     */
    public function add(ShippingMethodRequest $request): RedirectResponse
    {
        // GCC-14c slice 6: a row made with no market becomes the DEFAULT storefront's, which is the one market a restricted employee is
        // least likely to have meant and most likely to be unable to touch afterwards. So an employee of ONE country creates in it, and an
        // employee of several or of none is told to say which rather than having one chosen for them.
        // One who names a market that was added from the panel has said it.
        $market = $request->market();
        $refusal = $market === null ? app(StaffCountryScope::class)->whyItMayNotCreateAShippingRow() : null;

        if ($refusal !== null) {
            ToastMagic::error(translate($refusal));

            return redirect()->route('admin.business-settings.shipping-method.index');
        }

        $method = $this->shippingMethodRepo->add($this->courier->columnsOf(chosen: $request->carriedBy())
            + $this->shippingMethodService->addShippingMethodData(request: $request, addedBy: 'admin', market: $market));
        $this->words->keep(model: $method, fields: ShippingMethod::WORDS, request: $request);

        updateSetupGuideCacheKey(key: 'shipping_method', panel: 'admin');
        ToastMagic::success(translate('successfully_added'));
        return redirect()->route('admin.business-settings.shipping-method.index');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function updateStatus(Request $request): JsonResponse
    {
        $this->shippingMethodRepo->update(id: $request['id'], data: ['status' => $request->get('status', 0)]);
        updateSetupGuideCacheKey(key: 'shipping_method', panel: 'admin');
        return response()->json(['success' => 1, 'message' => translate('Status_updated_successfully')], status: 200);
    }

    /**
     * The edit form of one shipping method, or a refusal if there is no such method.
     *
     * Two things were wrong here and the second is why the first was never noticed.
     *
     * The method was handed to the view whatever the lookup answered, null included, and
     * `admin-views.shipping-method.update-view` reads `$method['id']` to build the form's action, so an id no row matches was a 500 on a
     * GET an operator reaches by following a stale link or editing the address bar. Its own twin,
     * `Vendor\Shipping\ShippingMethodController::getUpdateView`, has always refused and redirected. Same family as 8cb4c881 and card
     * #160.
     *
     * And the id 1 was refused with `back()` and no message at all, which looked like a protected platform default and is not one:
     * `update()`, `updateStatus()` and `delete()` in this same file take ANY id, 1 included, and `admin-views.shipping-method.index`
     * renders the edit link for every row it lists. So the branch stopped an operator SEEING a row they may already rewrite and delete,
     * and stopped them silently. Whatever row 1 is in an installed database -- `shipping_methods` has no create migration in this
     * repository, so nothing here can say -- the read is no narrower than the writes beside it, and the refusal that is left is the one
     * about a row that is not there.
     *
     * `shipping_method_is_unavailable` is the key `RestAPI/v1/ShippingMethodController` and `Customer/SystemController` already answer for
     * a method that cannot be served, and it has a text in all seven locales, so no new word enters the application.
     */
    public function getUpdateView(string|int $id): View|RedirectResponse
    {
        $method = $this->shippingMethodRepo->getFirstWhere(params: ['id' => $id]);
        if (!$method) {
            ToastMagic::error(translate('shipping_method_is_unavailable'));
            return redirect()->route('admin.business-settings.shipping-method.index');
        }

        return view('admin-views.shipping-method.update-view', [...compact('method'), 'newMarkets' => $this->newMarkets]);
    }

    /**
     * @param ShippingMethodRequest $request
     * @param string|int $id
     * @return RedirectResponse
     * @throws Exception
     */
    public function update(ShippingMethodRequest $request, string|int $id): RedirectResponse
    {
        $method = $this->shippingMethodRepo->getFirstWhere(params: ['id' => $id]);
        $data = $this->shippingMethodService->addShippingMethodData(
            request: $request,
            addedBy: 'admin',
            market: $this->newMarkets->marketOfTheMethod(id: $id),
            pricedIn: $method?->{StorefrontShippingMethods::COLUMN},
        );
        $this->shippingMethodRepo->update(id: $id, data: $this->courier->columnsOf(chosen: $request->carriedBy(), method: $method) + $data);
        $this->words->keep(model: $method, fields: ShippingMethod::WORDS, request: $request);
        $this->categoryShippingRepo->updateWhere(params: ['shipping_method_id' => $id], data: ['shipping_cost' => $data['cost']]);
        updateSetupGuideCacheKey(key: 'shipping_method', panel: 'admin');
        ToastMagic::success(translate('successfully_updated'));
        return redirect()->route('admin.business-settings.shipping-method.index');
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function delete(Request $request): RedirectResponse
    {
        $this->shippingMethodRepo->delete(params: ['id' => $request['id']]);
        return redirect()->back();
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function updateShippingResponsibility(Request $request): RedirectResponse
    {
        $this->businessSettingRepo->updateOrInsert(type: 'shipping_method', value: $request['shipping_method']);

        updateSetupGuideCacheKey(key: 'shipping_method', panel: 'admin');
        ToastMagic::success(translate('successfully_updated'));
        return redirect()->route('admin.business-settings.shipping-method.index');
    }

}
