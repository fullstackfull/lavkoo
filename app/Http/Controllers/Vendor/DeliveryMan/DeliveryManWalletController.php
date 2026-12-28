<?php

namespace App\Http\Controllers\Vendor\DeliveryMan;

use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Contracts\Repositories\DeliveryManTransactionRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Vendor\Dashboard;
use App\Enums\ViewPaths\Vendor\DeliveryManWallet;
use App\Enums\Wallet\CourierCashCollection;
use App\Events\CashCollectEvent;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\DeliveryManWalletRequest;
use App\Repositories\OrderStatusHistoryRepository;
use App\Services\DeliveryManBalanceService;
use App\Services\DeliveryManService;
use App\Services\DeliveryManWalletService;
use App\Traits\CommonTrait;
use App\Traits\PushNotificationTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse;

class DeliveryManWalletController extends BaseController
{
    use CommonTrait;
    use PushNotificationTrait;

    /**
     * @param DeliveryManRepositoryInterface $deliveryManRepo
     * @param DeliveryManWalletService $deliveryManWalletService
     * @param DeliveryManTransactionRepositoryInterface $deliveryManTransactionRepo
     * @param OrderRepositoryInterface $orderRepo
     * @param OrderStatusHistoryRepository $orderStatusHistoryRepo
     * @param DeliveryManService $deliveryManService
     * @param DeliveryManBalanceService $balances
     */
    public function __construct(
        private readonly DeliveryManRepositoryInterface $deliveryManRepo,
        private readonly DeliveryManWalletService       $deliveryManWalletService,
        private readonly DeliveryManTransactionRepositoryInterface  $deliveryManTransactionRepo,
        private readonly OrderRepositoryInterface       $orderRepo,
        private readonly OrderStatusHistoryRepository   $orderStatusHistoryRepo,
        private readonly DeliveryManService             $deliveryManService,
        private readonly DeliveryManBalanceService      $balances,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|int|null $type
     * @return \Illuminate\Contracts\View\View|Collection|LengthAwarePaginator|callable|\Illuminate\Http\RedirectResponse|null
     */
    public function index(?Request $request, string|int $type = null): \Illuminate\Contracts\View\View|Collection|LengthAwarePaginator|null|callable|\Illuminate\Http\RedirectResponse
    {
        return $this->getView(id: $type);
    }


    /**
     * @param string|int $id
     * @return RedirectResponse|View
     */
    public function getView(string|int $id): RedirectResponse|View
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['seller_id' => auth('seller')->id(), 'id' => $id], relations: ['wallet']);
        abort_if(boolean: !$deliveryMan, code: 404);
        if (isset($deliveryMan->wallet)) {
            $withdrawAbleBalance = $this->delivery_man_withdrawable_balance($deliveryMan['id']);
        } else {
            $withdrawAbleBalance = null;
        }
        $riderAccount = $this->balances->accountOf(deliveryManId: $deliveryMan['id']);
        return view(DeliveryManWallet::INDEX[VIEW], compact('deliveryMan', 'withdrawAbleBalance', 'riderAccount'));
    }

    /**
     * @param Request $request
     * @param string|int $id
     * @return RedirectResponse|View
     */
    public function getOrderHistory(Request $request, string|int $id): RedirectResponse|View
    {
        $searchValue = $request['search'];
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['seller_id' => auth('seller')->id(), 'id' => $id], relations: ['wallet']);
        abort_if(boolean: !$deliveryMan, code: 404);
        $orders = $this->orderRepo->getDeliveryManOrderListWhere(addedBy: 'seller', searchValue: $searchValue, filters: ['delivery_man_id' => $id], dataLimit: PagedList::sizeOrTheShopsDefault());
        $orders->load('orderStatusHistory');
        return view(DeliveryManWallet::ORDER_HISTORY[VIEW], compact('deliveryMan', 'orders', 'searchValue'));
    }

    /**
     * @param string|int $order
     * @return View
     */
    public function getOrderStatusHistory(string|int $order): View
    {
        $ownOrder = $this->orderRepo->getFirstWhere(params: ['id' => $order, 'seller_id' => auth('seller')->id(), 'seller_is' => 'seller']);
        abort_if(boolean: !$ownOrder, code: 404);
        $histories = $this->orderStatusHistoryRepo->getListWhere(filters: ['order_id' => $ownOrder['id']])->sortBy('id')->values();
        return view(DeliveryManWallet::ORDER_STATUS_HISTORY[VIEW], compact('histories'));
    }

    /**
     * @param Request $request
     * @param string|int $id
     * @return RedirectResponse|View
     */
    public function getEarningListView(Request $request, string|int $id): RedirectResponse|View
    {
        $vendorId = auth('seller')->id();
        $searchValue = $request['search'];
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['seller_id' => auth('seller')->id(), 'id' => $id], relations: ['wallet']);
        abort_if(boolean: !$deliveryMan, code: 404);
        $orders = $this->orderRepo->getListWhere(
            searchValue: $searchValue,
            filters: [
                'delivery_man_id'=>  $id,
                'seller_id'=>  $vendorId,
                ],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $totalEarn = self::delivery_man_total_earn($id);
        $withdrawableBalance = self::delivery_man_withdrawable_balance($id);
        $riderAccount = $this->balances->accountOf(deliveryManId: $deliveryMan['id']);
        return view(DeliveryManWallet::EARNING[VIEW], compact('deliveryMan', 'orders', 'totalEarn', 'withdrawableBalance', 'searchValue', 'riderAccount'));
    }

    /**
     * @param string|int $id
     * @return View
     *
     */
    public function getCashCollectView(string|int $id): View|RedirectResponse
    {
        $vendorId = auth('seller')->id();
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(
            params: ['seller_id' => $vendorId, 'id' => $id],
            relations: ['wallet']
        );
        if (!$deliveryMan) {
            ToastMagic::error(translate('no_data_found'));

            return redirect()->route('vendor.delivery-man.list');
        }
        $transactions = $this->deliveryManTransactionRepo->getListWhere(
            orderBy:['id'=>'desc'],
            filters: ['delivery_man_id' => $deliveryMan['id'], 'transaction_type' => 'cash_in_hand'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );
        $riderAccount = $this->balances->accountOf(deliveryManId: $deliveryMan['id']);
        return view(DeliveryManWallet::CASH_COLLECT[VIEW], compact('deliveryMan', 'transactions', 'riderAccount'));
    }

    /**
     * @param DeliveryManWalletRequest $request
     * @param string|int $id
     * @return RedirectResponse
     * @function receiveCashAdd ,receiving cash from delivery man
     */
    /**
     * The shop takes cash one of its delivery men is holding, and records the hand-over.
     *
     * The ledger row used to be written before the balance it belongs to, outside any transaction and with nothing holding the wallet, so
     * two collections at once wrote two rows against one hand-over while the balance fell once, and a failed save left a row that moved no
     * money. {@see DeliveryManWalletService::collect()} writes the row and the balance together under the wallet's own row lock, and asks
     * there whether the delivery man works for this shop -- otherwise a shop could collect against another shop's courier by sending that
     * courier's id.
     */
    public function collectCash(DeliveryManWalletRequest $request, string|int $id): RedirectResponse
    {
        $currencyCode = $request['currency_code'];
        $amount = withinTheCurrencyOf(currencyCode: $currencyCode, callback: static fn (): float|int => currencyConverter(amount: $request['amount'] ?? 0));
        $collection = $this->deliveryManWalletService->collect(
            deliveryManId: $id,
            collectedBy: 'seller',
            collectorId: auth('seller')->id(),
            forSellerId: auth('seller')->id(),
            amountInBaseMoney: $amount,
            currencyCode: $currencyCode,
        );

        if ($collection === CourierCashCollection::NotThisSellersCourier) {
            ToastMagic::warning(translate('access_Denied') . '!');
            return redirect()->back();
        }

        if ($collection === CourierCashCollection::NameTheCurrency) {
            ToastMagic::warning(translate('this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over'));
            return redirect()->back();
        }

        if (!$collection->wasCollected()) {
            ToastMagic::warning(translate('receive_amount_can_not_be_more_than_cash_in_hand') . '!');
            return redirect()->back();
        }

        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $id]);
        if (!empty($deliveryMan['fcm_token'])) {
            CashCollectEvent::dispatch(
                'cash_collect_by_seller_message',
                'delivery_man',
                $deliveryMan['app_language'] ?? getDefaultLanguage(),
                $amount,
                $deliveryMan['fcm_token'],
                $currencyCode,
            );
        }

        ToastMagic::success(translate('amount_receive_successfully') . '!');
        return back();
    }
}
