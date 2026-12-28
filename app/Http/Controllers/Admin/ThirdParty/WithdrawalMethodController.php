<?php

namespace App\Http\Controllers\Admin\ThirdParty;

use App\Contracts\Repositories\WithdrawalMethodRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\WithdrawalMethodRequest;
use App\Services\Storefront\MarketOfASettingsRow;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\WithdrawalMethodService;
use App\Traits\CommonTrait;
use App\Traits\PaginatorTrait;
use App\Traits\PushNotificationTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WithdrawalMethodController extends BaseController
{
    private const TABLE = 'withdrawal_methods';

    use PaginatorTrait;
    use CommonTrait;
    use PushNotificationTrait;

    public function __construct(
        private readonly WithdrawalMethodRepositoryInterface $withdrawalMethodRepo,
        private readonly MarketOfASettingsRow $markets,
        private readonly StorefrontMarketRows $marketRows,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $withdrawalMethods = $this->withdrawalMethodRepo->getListWhere(
            orderBy: ['id'=>'desc'],
            searchValue: requestString('searchValue') ?: null,
            dataLimit:PagedList::sizeOrTheShopsDefault()
        );

        return view('admin-views.vendor.withdraw-methods-list', compact('withdrawalMethods'));
    }

    public function getAddView(): View
    {
        return view('admin-views.vendor.withdraw-methods-create');
    }

    public function getUpdateView($id): View|RedirectResponse
    {
        $withdrawalMethod = $this->withdrawalMethodRepo->getFirstWhere(params: ['id' => $id]);
        if (!$withdrawalMethod) {
            ToastMagic::error(translate('no_data_found'));

            return redirect()->route('admin.third-party.withdraw-method.list');
        }

        return View('admin-views.vendor.withdraw-methods-edit', compact('withdrawalMethod'));
    }

    public function add(WithdrawalMethodRequest $request, WithdrawalMethodService $withdrawalMethodService): RedirectResponse
    {
        $market = $this->markets->attributesFrom(request: $request, table: self::TABLE);
        $dataCount = $this->withdrawalMethodRepo->getListWhere(filters: $market, dataLimit: 'all')->count();
        $withdrawalMethod = $this->withdrawalMethodRepo->getFirstWhere(params: ['method_name' => $request['method_name']] + $market);
        $data = $withdrawalMethodService->getProcessedData(request:$request, dataCount:$dataCount) + $market;

        if ($withdrawalMethod) {
            $this->withdrawalMethodRepo->update(id: $withdrawalMethod['id'], data: $data);
            $withdrawalMethodID = $withdrawalMethod['id'];
        }else {
            $withdrawalMethodObject = $this->withdrawalMethodRepo->add(data: $data);
            $withdrawalMethodID = $withdrawalMethodObject['id'];
        }

        if ($request->has('is_default') && $request['is_default'] == '1') {
            $this->leaveOneDefault(id: $withdrawalMethodID, isDefaultOfTheOthers: 0);
        }

        ToastMagic::success(translate('withdrawal_method_added_successfully'));
        return redirect()->route('admin.third-party.withdraw-method.list');
    }

    public function delete($id): RedirectResponse
    {
        $this->withdrawalMethodRepo->delete(params:['id'=>$id]);
        ToastMagic::success(translate('withdraw_method_removed_successfully'));
        return back();
    }

    public function updateDefaultStatus(Request $request): JsonResponse
    {
        $withdrawalMethod = $this->withdrawalMethodRepo->getFirstWhere(params: ['id' => $request['id']]);
        $success = 0;
        if($withdrawalMethod['is_active'] && !$withdrawalMethod['is_default']) {
            $success = 1;
            $this->leaveOneDefault(id: $request['id'], isDefaultOfTheOthers: $withdrawalMethod['is_default']);
            $this->withdrawalMethodRepo->update(id:$request['id'], data: ['is_default' => !$withdrawalMethod['is_default']]);
        }
        return response()->json([
            'success' => $success,
            'fail' => !$success,
            'message' => translate(match (true) {
                (bool) $success => 'Status_updated_successfully',
                (bool) $withdrawalMethod['is_default'] => 'the_first_way_stays_until_another_takes_its_place',
                default => 'a_way_that_is_not_offered_cannot_stand_first',
            }),
        ], 200);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $withdrawalMethod = $this->withdrawalMethodRepo->getFirstWhere(params: ['id' => $request['id']]);
        $success = 0;
        if(!$withdrawalMethod['is_default']) {
            $success = 1;
            $this->withdrawalMethodRepo->update(
                id:$request['id'],data: ['is_active' => ($withdrawalMethod['is_active'] == 0 || $withdrawalMethod['is_active'] == null) ? 1 : 0]
            );
        }
        return response()->json([
            'success' => $success,
            'fail' => !$success,
            'message' => translate($success ? 'Status_updated_successfully' : 'the_first_way_stays_until_another_takes_its_place'),
        ], 200);
    }

    public function update(WithdrawalMethodRequest $request, WithdrawalMethodService $withdrawalMethodService): RedirectResponse
    {
        $market = $this->marketOf(id: $request['id']);
        $withdrawalMethod = $this->withdrawalMethodRepo->getFirstWhere(params: ['id' => $request['id']]);
        if(!isset($withdrawalMethod)) {
            ToastMagic::error(translate('Withdrawal_method_not_found'));
            return back();
        }
        $ofThatName = $this->withdrawalMethodRepo->getFirstWhere(params: ['method_name' => $request['method_name']] + $market);
        if ($ofThatName && $ofThatName['id'] != $withdrawalMethod['id']) {
            ToastMagic::error(translate('The_method_name_has_already_been_taken'));

            return back();
        }
        $count = $this->withdrawalMethodRepo->getListWhere(filters: $market, dataLimit: 'all')->count();
        $data = $withdrawalMethodService->getProcessedData(request:$request, dataCount:$count);
        $this->withdrawalMethodRepo->update(id: $withdrawalMethod['id'], data: $data);
        if ($request->has('is_default') && $request['is_default'] == '1') {
            $this->leaveOneDefault(id: $withdrawalMethod['id'], isDefaultOfTheOthers: 0);
            $this->withdrawalMethodRepo->update(id:$withdrawalMethod['id'], data: ['is_active' => 1]);
        }
        ToastMagic::success(translate('withdrawal_method_updated_successfully'));
        return redirect()->route('admin.third-party.withdraw-method.list');
    }

    /** Each market has one method it offers first, so making one the default takes the mark from the others of ITS market alone. */
    private function leaveOneDefault(int|string $id, mixed $isDefaultOfTheOthers): void
    {
        $this->withdrawalMethodRepo->updateWhereNotIn(params: ['id' => [$id]], data: ['is_default' => $isDefaultOfTheOthers], filters: $this->marketOf(id: $id));
    }

    /** @return array<string, string|null> the key of the market a method is of, and none while methods are of no market */
    private function marketOf(int|string|null $id): array
    {
        return $this->markets->isAsked(table: self::TABLE) ? $this->marketRows->marketKeyOf(table: self::TABLE, id: $id) : [];
    }
}
