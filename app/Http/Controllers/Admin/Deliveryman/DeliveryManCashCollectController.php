<?php

namespace App\Http\Controllers\Admin\Deliveryman;

use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Contracts\Repositories\DeliveryManTransactionRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\Wallet\CourierCashCollection;
use App\Events\CashCollectEvent;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Http\Requests\Admin\DeliveryManCashCollectRequest;
use App\Services\DeliveryManBalanceService;
use App\Services\DeliveryManWalletService;
use App\Services\Staff\StaffCountryScope;
use App\Traits\PushNotificationTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeliveryManCashCollectController extends BaseController
{
    use PushNotificationTrait;

    /**
     * @param DeliveryManRepositoryInterface $deliveryManRepo
     * @param DeliveryManTransactionRepositoryInterface $deliveryManTransactionRepo
     * @param DeliveryManBalanceService $balances
     */
    public function __construct(
        private readonly DeliveryManRepositoryInterface       $deliveryManRepo,
        private readonly DeliveryManTransactionRepositoryInterface $deliveryManTransactionRepo,
        private readonly DeliveryManBalanceService            $balances,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|RedirectResponse Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View|RedirectResponse
    {
        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id'=>$request['id']], relations: ['wallet']);
        if (!$deliveryMan) {
            ToastMagic::warning(translate('delivery_man_not_found'));
            return redirect()->route('admin.delivery-man.list');
        }

        $transactions = $this->deliveryManTransactionRepo->getListWhere(
            orderBy: ['id'=>'desc'],
            filters: ['delivery_man_id'=>$request['id']],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );

        $riderAccount = $this->balances->accountOf(
            deliveryManId: $request['id'],
            only: app(StaffCountryScope::class)->currenciesOfRiderMoneyOfTheRequest(),
        );

        return view('admin-views.delivery-man.earning-statement.collect-cash', compact('deliveryMan', 'transactions', 'riderAccount'));
    }


    /**
     * The platform takes cash a delivery man is holding, and records the hand-over.
     *
     * The ledger row used to be written before the balance it belongs to, outside any transaction and with nothing holding the wallet, so
     * two collections at once wrote two rows against one hand-over while the balance fell once. {@see DeliveryManWalletService::collect()}
     * writes the row and the balance together, under the wallet's own row lock, and the delivery man is told once the cash has moved.
     */
    public function getCashReceive(DeliveryManCashCollectRequest $request, $id, DeliveryManWalletService $walletService): RedirectResponse
    {
        $currencyCode = $request['currency_code'];
        $amount = withinTheCurrencyOf(currencyCode: $currencyCode, callback: static fn (): float|int => currencyConverter(amount: $request['amount']));

        $collection = $walletService->collect(
            deliveryManId: $id,
            collectedBy: 'admin',
            collectorId: 0,
            forSellerId: null,
            amountInBaseMoney: $amount,
            currencyCode: $currencyCode,
        );

        if (!$collection->wasCollected()) {
            ToastMagic::warning(translate($collection === CourierCashCollection::NameTheCurrency
                ? 'this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over'
                : 'receive_amount_can_not_be_more_than_cash_in_hand'));
            return back();
        }

        $deliveryMan = $this->deliveryManRepo->getFirstWhere(params: ['id' => $id]);
        if (!empty($deliveryMan['fcm_token'])) {
            CashCollectEvent::dispatch(
                'cash_collect_by_admin_message',
                'delivery_man',
                $deliveryMan['app_language'] ?? getDefaultLanguage(),
                $amount,
                $deliveryMan['fcm_token'],
                $currencyCode,
            );
        }

        ToastMagic::success(translate('amount_receive_successfully'));
        return back();
    }

}
