<?php

namespace App\Http\Controllers\Admin\Deliveryman;

use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\OrderStatusHistoryRepositoryInterface;
use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\ExportFileNames\Admin\DeliveryMan as DeliveryManExport;
use App\Exports\DeliveryManListExport;
use App\Exports\DeliveryManOrderHistory;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Http\Requests\Admin\DeliveryManAddRequest;
use App\Http\Requests\Admin\DeliveryManUpdateRequest;
use App\Services\Delivery\RidersOnTheRoad;
use App\Services\DeliveryManBalanceService;
use App\Services\DeliveryManService;
use App\Services\Staff\StaffCountryScope;
use App\Traits\CommonTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DeliveryManController extends Controller
{
    use CommonTrait;

    /** How many riders are drawn at the head of the list, those with the most orders on them. */
    private const DRAWN_ON_THE_ROAD = 22;

    /**
     * @param DeliveryManRepositoryInterface $deliveryManRepo
     * @param OrderRepositoryInterface $orderRepo
     * @param ReviewRepositoryInterface $reviewRepo
     * @param OrderStatusHistoryRepositoryInterface $orderStatusHistoryRepo
     * @param RidersOnTheRoad $road
     */
    public function __construct(
        private readonly DeliveryManRepositoryInterface        $deliveryManRepo,
        private readonly OrderRepositoryInterface              $orderRepo,
        private readonly ReviewRepositoryInterface             $reviewRepo,
        private readonly OrderStatusHistoryRepositoryInterface $orderStatusHistoryRepo,
        private readonly RidersOnTheRoad                       $road,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $relations = ['rating'];
        if ($request['sort_by'] == 'rating') {
            $relations = ['deliveredOrders', 'rating', 'review'];
        }
        $deliveryMens = $this->deliveryManRepo->getListWhere(
            searchValue: requestString('searchValue') ?: null,
            filters: ['seller_id' => 0, 'sort_by' => $request['sort_by'] ?? 'latest', ...$this->askedOfTheRoad()],
            relations: $relations,
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $riderIds = $deliveryMens->getCollection()->pluck('id');

        // The books of a rider name no country, so an employee of some countries is not shown them, as on the page of the earnings.
        $showsMoney = !app(StaffCountryScope::class)->restricts();

        return view('admin-views.delivery-man.list', [
            'deliveryMens' => $deliveryMens,
            'stands' => $this->road->count(),
            'onTheirWay' => $this->road->onTheirWay(most: self::DRAWN_ON_THE_ROAD),
            'carried' => $this->road->carriedBy(riderIds: $riderIds),
            'showsMoney' => $showsMoney,
            'cashOf' => $showsMoney ? $this->road->cashOf(riderIds: $riderIds) : collect(),
            'cashInAllHands' => $showsMoney ? $this->road->cashInAllHands() : collect(),
        ]);
    }

    /** @return array{stands: string|null, holds: bool} what the head of the list narrows it to */
    private function askedOfTheRoad(): array
    {
        return [
            'stands' => requestString('stands') ?: null,
            'holds' => requestString('holds') === '1' && !app(StaffCountryScope::class)->restricts(),
        ];
    }

    public function getAddView(Request $request): View
    {
        $telephoneCodes = TELEPHONE_CODES;
        return view('admin-views.delivery-man.index', compact('telephoneCodes'));
    }

    /**
     * Turn one in-house delivery man on or off, or refuse if this screen has no such man.
     *
     * The toggle took the id straight to `DeliveryManRepository::update()`, which reads `->find($id)->update(...)`: an
     * id no row matches was a fatal on null, and an id belonging to a SELLER's delivery man was flipped from the
     * platform operator's screen. Neither is reachable by clicking -- `index()` lists `['seller_id' => 0]` and
     * `admin-views.delivery-man.list` is the only caller of this route -- but a crafted POST reaches both, and the
     * screen is the operator's, so the clause its own list and its own `update()` already read by belongs here too.
     *
     * `Vendor\DeliveryMan\DeliveryManController::updateStatus` answers `response()->json([], 404)` for a man that is
     * not its seller's; this is the same refusal with the sentence the admin's JSON already carries for the happy
     * path. `delivery_man_not_found` resolves in all seven locales, so no new word enters the application.
     */
    public function updateStatus(Request $request): JsonResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $request['id'], 'seller_id' => 0]);
        if (!$deliveryMan) {
            return response()->json(['message' => translate('delivery_man_not_found')], 404);
        }

        $this->deliveryManRepo->update(id: $deliveryMan['id'], data: ['is_active' => $request->get('status', 0)]);
        return response()->json(['message' => translate("status_updated_successfully")], 200);
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $relations = ['rating'];
        if ($request['sort_by'] == 'rating') {
            $relations = ['deliveredOrders', 'rating', 'review'];
        }

        $deliveryMens = $this->deliveryManRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['seller_id' => 0, 'sort_by' => $request['sort_by'] ?? 'latest', ...$this->askedOfTheRoad()],
            relations: $relations,
            dataLimit: 'all',
        );

        $active = $deliveryMens->where('is_active', 1)->count();
        $inactive = $deliveryMens->where('is_active', 0)->count();
        return Excel::download(new DeliveryManListExport([
            'delivery_men' => $deliveryMens,
            'search' => $request['searchValue'],
            'active' => $active,
            'inactive' => $inactive,
        ]), 'Delivery-Man-List.xlsx'
        );
    }

    /**
     * The edit form of one in-house delivery man, or a refusal if there is no such man on this screen.
     *
     * The row was handed to the view whatever the lookup answered, null included, and `admin-views.delivery-man.edit`
     * reads `$deliveryMan['id']` on its first line to build the form's action, so a stale link or a hand-edited
     * address bar was a 500 on a GET. The read was also unscoped where the POST it submits to is not: `update()`
     * below reads `['id' => $id, 'seller_id' => 0]`, so the form could render a seller's man and then be refused on
     * save. Same clause, same screen, same family as 49fb9186 and card #300.
     */
    public function getUpdateView($id): View|RedirectResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $id, 'seller_id' => 0]);
        if (!$deliveryMan) {
            ToastMagic::error(translate('delivery_man_not_found') . '!');
            return redirect()->route('admin.delivery-man.list');
        }

        $telephoneCodes = TELEPHONE_CODES;
        return view('admin-views.delivery-man.edit', compact('deliveryMan', 'telephoneCodes'));
    }


    public function add(DeliveryManAddRequest $request, DeliveryManService $deliveryManService): JsonResponse|RedirectResponse
    {
        $dataArray = $deliveryManService->getDeliveryManAddData(request: $request, addedBy: 'admin');
        $this->deliveryManRepo->add(data: $dataArray);
        return response()->json(['message' => translate('delivery_man_added_successfully')]);
    }


    public function update(DeliveryManUpdateRequest $request, $id, DeliveryManService $deliveryManService): JsonResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $id, 'seller_id' => 0]);
        // The clause above is this screen's, and nothing acted on its answer: `$deliveryMan['id']` below and
        // `$deliveryMan['image']` further down are both read on null, so an id outside it was a 500 rather than the
        // refusal the vendor's twin has carried since its own ownership fix. Fail closed, in that twin's words.
        if (!$deliveryMan) {
            return response()->json(['errors' => translate('delivery_man_not_found')], 404);
        }

        $deliveryManExists = $this->deliveryManRepo->getFirstWhere(params: ['phone' => $request['phone'], 'country_code' => $request['country_code']]);

        if (isset($deliveryManExists) && $deliveryManExists['id'] != $deliveryMan['id']) {
            return response()->json(['errors' => [['code' => 'phone', 'message' => translate('this_phone_number_is_already_taken')]]]);
        }
        $dataArray = $deliveryManService->getDeliveryManUpdateData(
            request: $request,
            addedBy: 'admin',
            identityImages: $deliveryMan['identity_image'] ?? [],
            deliveryManImage: $deliveryMan['image']
        );
        $this->deliveryManRepo->update(id: $id, data: $dataArray);
        return response()->json(['message' => translate('delivery_man_updated_successfully')]);
    }


    /**
     * Remove one in-house delivery man, or refuse if this screen has no such man.
     *
     * `DeliveryManService::deleteImages(object $deliveryMan)` does not take null, so an id no row matches was a
     * TypeError -- a 500 raised in the line before the delete it was asked for. The read was unscoped as well, so a
     * crafted POST deleted a SELLER's delivery man, together with their uploaded identity images, from the platform
     * operator's screen; `admin-views.delivery-man.list`, the only caller of this route, is built with
     * `['seller_id' => 0]`, so the clause takes away nothing an operator can reach by clicking.
     *
     * Both halves are what `Vendor\DeliveryMan\DeliveryManController::delete` already does, in the same key. The
     * service's signature stays non-nullable on purpose: a null man is the caller's mistake, and the type is what
     * caught it.
     */
    public function delete(Request $request, DeliveryManService $deliveryManService): RedirectResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $request['id'], 'seller_id' => 0]);
        if (!$deliveryMan) {
            ToastMagic::error(translate('delivery_man_not_found') . '!');
            return back();
        }

        $deliveryManService->deleteImages(deliveryMan: $deliveryMan);
        $deliveryMan->delete();
        ToastMagic::success(translate('Delivery_man_removed'));
        return back();
    }

    private function nobodyIsThere(): RedirectResponse
    {
        ToastMagic::warning(translate('delivery_man_not_found'));

        return redirect()->route('admin.delivery-man.list');
    }

    public function getEarningOverview(Request $request, $id): View|RedirectResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $id], relations: ['wallet']);
        if (!$deliveryMan) {
            return $this->nobodyIsThere();
        }

        $withdrawalableBalance = isset($deliveryMan->wallet) ? self::delivery_man_withdrawable_balance($id) : null;
        $riderAccount = app(DeliveryManBalanceService::class)->accountOf(deliveryManId: $id);
        return view('admin-views.delivery-man.earning-statement.overview', compact('deliveryMan', 'withdrawalableBalance', 'riderAccount'));
    }

    public function getOrderHistoryList(Request $request, $id): View|RedirectResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(
            params: ['id' => $id],
            relations: ['wallet'],
        );
        if (!$deliveryMan) {
            return $this->nobodyIsThere();
        }

        $orders = $this->orderRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['delivery_man_id' => $id, 'whereHas_deliveryMan' => 0],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $orders->load('orderStatusHistory');

        return view('admin-views.delivery-man.earning-statement.active-log', [
            'deliveryMan' => $deliveryMan,
            'orders' => $orders,
            'parcels' => $this->road->parcelsOf(riderId: $id),
        ]);
    }

    public function getOrderHistoryListExport(Request $request, $id, DeliveryManService $deliveryManService): BinaryFileResponse|RedirectResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(
            params: ['id' => $id],
            relations: ['wallet'],
        );
        if (!$deliveryMan) {
            return $this->nobodyIsThere();
        }

        $totalOrders = $this->orderRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            filters: ['delivery_man_id' => $id, 'whereHas_deliveryMan' => 0],
            dataLimit: 'all',
        );

        $orders = $this->orderRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['delivery_man_id' => $id,
                'whereHas_deliveryMan' => 0,
                // is_string, not truthiness: `?order_status[]=x` is truthy and explode() rejects it.
                'whereIn_order_status' => is_string($request['order_status']) && $request['order_status'] !== '' ? explode(',', $request['order_status']) : 'all',
                'whereIn_payment_status' => is_string($request['payment_status']) && $request['payment_status'] !== '' ? explode(',', $request['payment_status']) : 'all'
            ],
            dataLimit: 'all',
        );
        $data = $deliveryManService->getOrderHistoryListExportData(request: $request, deliveryMan: $deliveryMan, orders: $orders);
        $data['totalOrders'] = count($totalOrders);

        $fileName = $request['type'] == 'earn' ? DeliveryManExport::EXPORT_EARNING_LIST_XLSX : DeliveryManExport::EXPORT_ORDER_LIST_XLSX;
        return Excel::download(new DeliveryManOrderHistory($data), $fileName);
    }

    public function getOrderWiseEarningView(Request $request, $id): View|RedirectResponse
    {
        $orders = $this->orderRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['delivery_man_id' => $id, 'whereHas_deliveryMan' => 0],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(
            params: ['id' => $id],
            relations: ['wallet'],
        );
        if (!$deliveryMan) {
            return $this->nobodyIsThere();
        }

        $totalEarn = self::delivery_man_total_earn($id);
        $withdrawalableBalance = self::delivery_man_withdrawable_balance($id);
        $riderAccount = app(DeliveryManBalanceService::class)->accountOf(deliveryManId: $id);
        return view('admin-views.delivery-man.earning-statement.earning', compact(
            'deliveryMan',
            'totalEarn',
            'withdrawalableBalance',
            'orders',
            'riderAccount',
        ));
    }

    public function getOrderWiseEarningListByFilter(Request $request, $id): JsonResponse
    {
        $currentFilters = array_map(
            static fn (mixed $asked): array|string => in_array($asked, [null, 'all'], true) ? 'all' : (array) $asked,
            ['order_status' => $request['order_status'], 'payment_status' => $request['payment_status']],
        );
        $orders = $this->orderRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'delivery_man_id' => $id,
                'whereHas_deliveryMan' => 0,
                'whereIn_order_status' => $currentFilters['order_status'],
                'whereIn_payment_status' => $currentFilters['payment_status'],
            ],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );

        return response()->json([
            'view' => view('admin-views.delivery-man.earning-statement._table', compact('orders', 'currentFilters'))->render(),
            'count' => $orders->total(),
        ]);
    }

    public function getOrderStatusHistory($order): View
    {
        $histories = $this->orderStatusHistoryRepo->getListWhere(filters: ['order_id' => $order], dataLimit: 'all');
        return view('admin-views.delivery-man.earning-statement._order-status-history', compact('histories'));
    }

    public function getRatingView(Request $request, $id): View|RedirectResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $id, 'seller_id' => 0], relations: ['review']);
        if (!$deliveryMan) {
            ToastMagic::warning(translate('invaild_review'));
            return redirect(route('admin.delivery-man.list'));
        }

        $reviews_collection = $this->reviewRepo->getListWhere(
            orderBy: ['updated_at' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'delivery_man_id' => $id,
                'from' => $request['from_date'],
                'to' => $request['to_date'],
                'rating' => $request['rating'],
            ],
            relations: ['customer'],
            dataLimit: 'all',
        );

        return view('admin-views.delivery-man.rating', [
            'deliveryMan' => $deliveryMan,
            'reviews' => $reviews_collection->paginate(PagedList::sizeOrTheShopsDefault()),
            'total' => $reviews_collection->count(),
            'averageRating' => $reviews_collection->avg('rating'),
            'one' => $reviews_collection->where('rating', 1)->count(),
            'two' => $reviews_collection->where('rating', 2)->count(),
            'three' => $reviews_collection->where('rating', 3)->count(),
            'four' => $reviews_collection->where('rating', 4)->count(),
            'five' => $reviews_collection->where('rating', 5)->count(),
        ]);
    }

}
