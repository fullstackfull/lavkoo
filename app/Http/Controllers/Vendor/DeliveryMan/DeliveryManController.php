<?php

namespace App\Http\Controllers\Vendor\DeliveryMan;

use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\ExportFileNames\Admin\DeliveryMan as DeliveryManExport;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Vendor\Dashboard;
use App\Exports\DeliveryManListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\DeliveryManRequest;
use App\Http\Requests\Vendor\DeliveryManUpdateRequest;
use App\Services\Delivery\RidersOfAShop;
use App\Services\Delivery\RidersOnTheRoad;
use App\Services\DeliveryManService;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DeliveryManController extends BaseController
{
    /**
     * @param DeliveryManRepositoryInterface $deliveryManRepo
     * @param ReviewRepositoryInterface $reviewRepo
     * @param DeliveryManService $deliveryManService
     * @param VendorRepositoryInterface $vendorRepo
     * @param RidersOfAShop $riders
     */
    public function __construct(
        private readonly DeliveryManRepositoryInterface $deliveryManRepo,
        private readonly ReviewRepositoryInterface      $reviewRepo,
        private readonly DeliveryManService             $deliveryManService,
        private readonly VendorRepositoryInterface      $vendorRepo,
        private readonly RidersOfAShop                  $riders,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        return $this->getAddView();
    }

    /**
     * @return View
     * @function index is the starting point of a controller
     */
    public function getAddView(): View
    {
        $telephoneCodes = TELEPHONE_CODES;
        return view('vendor-views.delivery-man.index', compact('telephoneCodes'));
    }

    /**
     * @param DeliveryManRequest $request
     * @return JsonResponse
     * @function add  is the adding request data to delivery_men table
     */
    public function add(DeliveryManRequest $request): JsonResponse
    {
        $phone = str_replace(('+' . $request['country_code']), '', $request['phone']);
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['phone' => $phone]);
        if ($deliveryMan) {
            return response()->json(['errors' => translate('this_phone_number_is_already_taken')]);
        }
        $this->deliveryManRepo->add($this->deliveryManService->getDeliveryManAddData(
            request: $request,
            addedBy: 'seller')
        );
        return response()->json(['message' => translate('delivery_man_added_successfully')]);
    }

    /**
     * @param Request $request
     * @return RedirectResponse|View
     * @function getList ,showing the deliveryMan list
     */
    public function getListView(Request $request): RedirectResponse|View
    {
        $searchValue = $request['search'];
        $vendorId = (int) auth('seller')->id();
        $deliveryMen = $this->deliveryManRepo->getListWhere(
            searchValue: $searchValue,
            filters: $this->askedOfTheRiders(request: $request),
            relations: ['rating', 'wallet'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );

        return view('vendor-views.delivery-man.list', [
            'deliveryMen' => $deliveryMen,
            'searchValue' => $searchValue,
            'glance' => $this->riders->atAGlance(sellerId: $vendorId),
            'each' => $this->riders->each(riders: $deliveryMen->getCollection(), sellerId: $vendorId),
        ]);
    }

    /** @return array<string, mixed> what the page and its export narrow the riders of this shop to */
    private function askedOfTheRiders(Request $request): array
    {
        return [
            'seller_id' => auth('seller')->id(),
            'sort_by' => $request['sort_by'] ?? 'latest',
            'stands' => requestString('stands') === RidersOnTheRoad::ROAD ? RidersOnTheRoad::ROAD : null,
            'holds' => requestString('holds') === '1',
        ];
    }

    /**
     * The edit form of one of this seller's delivery men, or a refusal if the seller has no such man.
     *
     * The return type already read `RedirectResponse|View` and no redirect was ever written. The row was handed to
     * the view whatever the ownership clause answered, and `vendor-views.delivery-man.update-view` reads
     * `$deliveryMan['id']` on its first line, so another seller's id -- or a stale link to a man since deleted -- was
     * a 500 instead of the refusal `update()`, `updateStatus()` and `delete()` in this same file all make.
     */
    public function getUpdateView(string|int $id): RedirectResponse|View
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['seller_id' => auth('seller')->id(), 'id' => $id]);
        if (!$deliveryMan) {
            ToastMagic::error(translate('delivery_man_not_found') . '!');
            return redirect()->route('vendor.delivery-man.list');
        }

        $telephoneCodes = TELEPHONE_CODES;
        return view('vendor-views.delivery-man.update-view', compact('deliveryMan', 'telephoneCodes'));
    }

    /**
     * @param DeliveryManUpdateRequest $request
     * @param string|int $id
     * @return JsonResponse
     * @function update ,update the deliveryMan data
     */
    public function update(DeliveryManUpdateRequest $request, string|int $id): JsonResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params:['seller_id' => auth('seller')->id(), 'id' => $id]);
        // Ownership guard: the write below keys off the raw $id, so a seller could otherwise edit
        // another seller's delivery man. Fail closed explicitly rather than relying on a null-deref.
        if (!$deliveryMan) {
            return response()->json(['errors' => translate('delivery_man_not_found')], 404);
        }
        $deliveryManExists = $this->deliveryManRepo->getFirstWhere(params:['phone' => $request['phone'], 'country_code' => $request['country_code']]);
        if (isset($deliveryManExists) && $deliveryManExists['id'] != $deliveryMan['id']) {
            return response()->json(['errors' => translate('this_phone_number_is_already_taken')]);
        }
        $this->deliveryManRepo->update($deliveryMan['id'], $this->deliveryManService->getDeliveryManUpdateData(
            request: $request,
            addedBy: 'seller',
            identityImages: $deliveryMan['identity_image'] ?? [],
            deliveryManImage: $deliveryMan['image'])
        );
        return response()->json(['message' => translate('delivery_man_updated_successfully')]);
    }

    /**
     * @param Request $request
     * @param string|int $id
     * @return JsonResponse
     * @function updateStatus ,update the deliveryMan status
     */
    public function updateStatus(Request $request, string|int $id): JsonResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['seller_id' => auth('seller')->id(), 'id' => $id]);
        if (!$deliveryMan) {
            return response()->json([], 404);
        }
        $this->deliveryManRepo->update($deliveryMan['id'], data: ['is_active' => $request['status']]);
        return response()->json([], 200);
    }

    /**
     * @param string|int $id
     * @return RedirectResponse|View
     * @function delete ,update the deliveryMan data
     */
    public function delete(string|int $id): RedirectResponse|View
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(['seller_id' => auth('seller')->id(), 'id' => $id]);
        // Ownership guard: the delete below keyed off the raw $id, so a seller could delete another
        // seller's delivery man. Fail closed and scope the delete to this seller.
        if (!$deliveryMan) {
            ToastMagic::error(translate('delivery_man_not_found') . '!');
            return redirect()->back();
        }
        $this->deliveryManService->deleteImages(deliveryMan: $deliveryMan);
        $this->deliveryManRepo->delete(params: ['id' => $deliveryMan['id'], 'seller_id' => auth('seller')->id()]);
        ToastMagic::success(translate('delivery-man_removed') . '!');
        return redirect()->back();
    }

    /**
     * @param Request $request
     * @param string|int $id
     * @return RedirectResponse|View
     */
    public function getRatingView(Request $request, string|int $id): RedirectResponse|view
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['seller_id' => auth('seller')->id(), 'id' => $id]);
        if (!$deliveryMan) {
            ToastMagic::warning(translate('invalid_review') . '!');
            return redirect()->route('vendor.delivery-man.list');
        }
        $searchValue = requestString('search') ?: null;
        $filters = [
            'delivery_man_id' => $id,
            'from' => requestString('from_date'),
            'to' => requestString('to_date'),
            'rating' => requestString('rating') ?: null,
        ];

        $everyReview = $this->reviewRepo->getListWhere(
            orderBy: ['updated_at' => 'desc'],
            searchValue: $searchValue,
            filters: $filters,
            relations: ['customer'],
            dataLimit: 'all');

        $total = $everyReview->count();
        $averageRatting = $everyReview->avg('rating');
        $one = $everyReview->where('rating', 1)->count();
        $two = $everyReview->where('rating', 2)->count();
        $three = $everyReview->where('rating', 3)->count();
        $four = $everyReview->where('rating', 4)->count();
        $five = $everyReview->where('rating', 5)->count();
        $reviews = $everyReview->paginate(PagedList::sizeOrTheShopsDefault());
        return view('vendor-views.delivery-man.rating', compact(
            'deliveryMan',
            'searchValue',
            'filters',
            'reviews',
            'averageRatting',
            'total',
            'one',
            'two',
            'three',
            'four',
            'five'
        ));

    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $deliveryMens = $this->deliveryManRepo->getListWhere(
            searchValue: $request['search'],
            filters: $this->askedOfTheRiders(request: $request),
            relations: ['rating'],
            dataLimit: 'all',
        );
        $active = $deliveryMens->where('is_active', 1)->count();
        $inactive = $deliveryMens->where('is_active', 0)->count();
        return Excel::download(new DeliveryManListExport([
            'data-from' => 'vendor',
            'vendor' => $vendor,
            'delivery_men' => $deliveryMens,
            'search' => $request['search'],
            'active' => $active,
            'inactive' => $inactive,
        ]), 'Delivery-Man-List.xlsx'
        );
    }
}
