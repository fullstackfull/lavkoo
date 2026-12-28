<?php

namespace App\Http\Controllers\Vendor\DeliveryMan;

use App\Contracts\Repositories\WithdrawRequestRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Vendor\Dashboard;
use App\Enums\ViewPaths\Vendor\DeliveryManWithdraw;
use App\Events\WithdrawStatusUpdateEvent;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\DeliveryManWithdrawRequest;
use App\Services\DeliveryManService;
use App\Services\DeliveryManWithdrawService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Exports\DeliveryManWithdrawRequestExport;
use Throwable;

class DeliveryManWithdrawController extends BaseController
{

    /**
     * @param WithdrawRequestRepositoryInterface $withdrawRequestRepo
     * @param DeliveryManWithdrawService $deliveryManWithdrawService
     * @param DeliveryManService $deliveryManService
     */
    public function __construct
    (
        private readonly WithdrawRequestRepositoryInterface   $withdrawRequestRepo,
        private readonly DeliveryManWithdrawService           $deliveryManWithdrawService,
        private readonly DeliveryManService                   $deliveryManService,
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
        $vendorId = auth('seller')->id();
        $withdrawRequests = $this->withdrawRequestRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'vendorId' => $vendorId,
                'whereNotNull' => 'delivery_man_id',
                'status' => $request['status'] ?? "all",
            ],
            relations: ['deliveryMan'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        return view(DeliveryManWithdraw::INDEX[VIEW], compact('withdrawRequests'));
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Throwable
     */
    public function getFiltered(Request $request): JsonResponse
    {
        $vendorId = auth('seller')->id();
        $withdrawRequests = $this->withdrawRequestRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'vendorId' => $vendorId,
                'whereNotNull' => 'delivery_man_id',
                'status' => $request['status']
            ],
            relations: ['deliveryMan'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        return response()->json([
            'view' => view(DeliveryManWithdraw::INDEX[TABLE_VIEW], compact('withdrawRequests'))->render(),
            'count' => $withdrawRequests->total(),
        ], 200);
    }

    /**
     * @param string|int $withdrawId
     * @return JsonResponse
     * @throws Throwable
     */
    public function getDetails(string|int $withdrawId): JsonResponse
    {
        $details = $this->withdrawRequestRepo->getFirstWhere(
            params: ['id' => $withdrawId, 'seller_id' => auth('seller')->id()],
            relations: ['deliveryMan']);
        abort_if(boolean: !$details, code: 404);

        return response()->json([
            'view' => view(DeliveryManWithdraw::DETAILS[VIEW], compact('details'))->render(),
        ]);
    }

    /**
     * @param DeliveryManWithdrawRequest $request
     * @param string|int $withdrawId
     * @return JsonResponse
     */
    public function updateStatus(DeliveryManWithdrawRequest $request, string|int $withdrawId): JsonResponse
    {
        $withdraw = $this->withdrawRequestRepo->getFirstWhere(params: ['id' => $withdrawId, 'seller_id' => auth('seller')->id()], relations: ['deliveryMan']);
        if (!$withdraw) {
            return response()->json(['error' => translate('Invalid_withdraw')]);
        }
        if (!$this->deliveryManWithdrawService->settle(request: $request, withdraw: $withdraw)) {
            return response()->json(['error' => translate('this_withdraw_request_has_already_been_processed')]);
        }

        if (!empty($withdraw->deliveryMan?->fcm_token)) {
            WithdrawStatusUpdateEvent::dispatch('withdraw_request_status_message', 'delivery_man', $withdraw->deliveryMan?->app_language ?? getDefaultLanguage(), $request['approved'], $withdraw->deliveryMan?->fcm_token);
        }
        if ($request['approved'] == 1) {
            return response()->json(['message' => translate('Delivery_man_payment_has_been_approved_successfully')]);
        } else {
            return response()->json(['message' => translate('Delivery_man_payment_request_has_been_Denied_successfully')]);
        }
    }


    /**
     *
     * @return BinaryFileResponse
     */
    public function exportList(Request $request): BinaryFileResponse
    {

        $vendorId = auth('seller')->id();
        $withdrawRequests = $this->withdrawRequestRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: [
                'vendorId' => $vendorId,
                'whereNotNull' => 'delivery_man_id',
                'status' => $request['status']
            ],
            relations: ['deliveryMan'],
            dataLimit: 'all'
        );
        $pendingRequest = $withdrawRequests->where('approved', 0)->count();
        $approvedRequest = $withdrawRequests->where('approved', 1)->count();
        $deniedRequest = $withdrawRequests->where('approved', 2)->count();
        $data = [
            'withdraw_request' => $withdrawRequests,
            'filter' => $request['status'],
            'searchValue' => $request['searchValue'],
            'pending_request' => $pendingRequest,
            'approved_request' => $approvedRequest,
            'denied_request' => $deniedRequest,
        ];
        return Excel::download(export: new DeliveryManWithdrawRequestExport($data), fileName: DeliveryManWithdraw::EXPORT[FILE_NAME]);
    }


}
