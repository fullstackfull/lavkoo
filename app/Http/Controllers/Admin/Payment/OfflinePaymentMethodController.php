<?php

namespace App\Http\Controllers\Admin\Payment;

use App\Contracts\Repositories\OfflinePaymentMethodRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeGatewaySettingsToStaffCountries;
use App\Http\Requests\Admin\OfflinePaymentMethodRequest;
use App\Models\OfflinePaymentMethod;
use App\Services\OfflinePaymentMethodService;
use App\Services\Payments\WaysToPayInEachMarket;
use App\Services\Storefront\MarketOfASettingsRow;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class OfflinePaymentMethodController extends BaseController
{
    /**
     * @param OfflinePaymentMethodRepositoryInterface $offlinePaymentMethodRepo
     * @param OfflinePaymentMethodService $offlinePaymentMethodService
     */
    public function __construct(
        private readonly OfflinePaymentMethodRepositoryInterface $offlinePaymentMethodRepo,
        private readonly OfflinePaymentMethodService             $offlinePaymentMethodService,
    )
    {
        // D2-08: a gateway's configuration is ONE row for the whole installation, so reading or rewriting it is not an act of one
        // market. An employee the country scopes restrict is answered like for a page that does not exist rather than being handed the
        // secret key every market takes card payments with. Inert while `gcc.staff.gateway_settings.scoped` is off.
        $this->middleware(ScopeGatewaySettingsToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $methods = $this->offlinePaymentMethodRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['status' => $request['status']],
            dataLimit: 10,
        );
        $isOpen = getWebConfig(name: 'offline_payment');

        return view('admin-views.third-party.offline-payment-method.index', [
            'methods' => $methods,
            'howMany' => [
                'all' => OfflinePaymentMethod::query()->count(),
                'active' => OfflinePaymentMethod::query()->where('status', 1)->count(),
                'inactive' => OfflinePaymentMethod::query()->where('status', 0)->count(),
            ],
            'waysToPay' => app(WaysToPayInEachMarket::class)->seenBy(admin: auth('admin')->user()),
            'isOpenToCustomers' => (int) (is_array($isOpen) ? $isOpen['status'] ?? 0 : $isOpen) === 1,
        ]);
    }

    /**
     * @param $request
     * @return View
     */


    /**
     * @return View
     */
    public function getAddView(): View
    {
        return view('admin-views.third-party.offline-payment-method.add-view');
    }

    /**
     * @param OfflinePaymentMethodRequest $request
     * @return JsonResponse
     */
    public function add(OfflinePaymentMethodRequest $request): JsonResponse
    {
        $methodInformation = $this->offlinePaymentMethodService->getMethodInformationData(request: $request);
        if (!is_array($methodInformation) && $methodInformation === false) {
            return response()->json([
                'status' => 0,
                'message' => translate('information_Input_Field_Name_must_be_unique'),
                'redirect_url' => '',
            ]);
        }
        $methodFields = $this->offlinePaymentMethodService->getMethodFieldsData(request: $request);
        $this->offlinePaymentMethodRepo->add($this->offlinePaymentMethodService->getOfflinePaymentMethodData(
            methodName: $request['method_name'],
            methodFields: $methodFields,
            methodInformation: $methodInformation, addOrUpdate: 'add'
        ) + app(MarketOfASettingsRow::class)->attributesFrom(request: $request, table: 'offline_payment_methods'));

        updateSetupGuideCacheKey(key: 'offline_payment_setup', panel: 'admin');
        return response()->json([
            'status' => 1,
            'message' => translate('offline_payment_method_added_successfully'),
            'redirect_url' => route('admin.third-party.offline-payment-method.index'),
        ]);
    }

    /**
     * @param string|int $id
     * @return View|RedirectResponse
     */
    public function getUpdateView(string|int $id): View|RedirectResponse
    {
        $method = $this->offlinePaymentMethodRepo->getFirstWhere(params: ['id' => $id]);
        if ($method) {
            return view('admin-views.third-party.offline-payment-method.update-view', compact('method'));
        } else {
            ToastMagic::error(translate('offline_payment_method_not_found'));
            return redirect()->route('admin.third-party.offline-payment-method.index');
        }
    }

    /**
     * @param OfflinePaymentMethodRequest $request
     * @param string|int $id
     * @return JsonResponse
     */
    public function update(OfflinePaymentMethodRequest $request, string|int $id): JsonResponse
    {
        $method = $this->offlinePaymentMethodRepo->getFirstWhere(params: ['id' => $id]);
        $methodInformation = $this->offlinePaymentMethodService->getMethodInformationData(request: $request);
        if (!$methodInformation) {
            return response()->json([
                'status' => 0,
                'message' => translate('information_Input_Field_Name_must_be_unique'),
                'redirect_url' => '',
            ]);
        }
        $methodFields = $this->offlinePaymentMethodService->getMethodFieldsData(request: $request);
        $this->offlinePaymentMethodRepo->update(id: $method['id'], data: $this->offlinePaymentMethodService->getOfflinePaymentMethodData(
            methodName: $request['method_name'],
            methodFields: $methodFields,
            methodInformation: $methodInformation, addOrUpdate: 'update'
        ));

        updateSetupGuideCacheKey(key: 'offline_payment_setup', panel: 'admin');
        return response()->json([
            'status' => 1,
            'message' => translate('offline_payment_method_update_successfully'),
            'redirect_url' => route('admin.third-party.offline-payment-method.index'),
        ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function updateStatus(Request $request): JsonResponse
    {
        $method = $this->offlinePaymentMethodRepo->getFirstWhere(params: ['id' => $request['id']]);
        if ($method) {
            $this->offlinePaymentMethodRepo->update(id: $method['id'], data: ['status' => $request->boolean('status') ? 1 : 0]);
            updateSetupGuideCacheKey(key: 'offline_payment_setup', panel: 'admin');
            return response()->json([
                'success_status' => 1,
                'message' => translate('status_updated_successfully'),
            ]);
        } else {
            return response()->json([
                'success_status' => 0,
                'message' => translate('status_update_failed'),
            ]);
        }
    }

    /**
     * @param Request $request
     * @return RedirectResponse
     */
    public function delete(Request $request): RedirectResponse
    {
        $method = $this->offlinePaymentMethodRepo->getFirstWhere(params: ['id' => $request['id']]);
        $this->offlinePaymentMethodRepo->delete(params: ['id' => $method['id']]);
        ToastMagic::success(translate('offline_payment_method_delete_successfully'));
        return redirect()->route('admin.third-party.offline-payment-method.index');
    }
}
