<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Enums\PagedList;
use App\Enums\Wallet\CourierCashCollection;
use App\Events\CashCollectEvent;
use App\Http\Controllers\Controller;
use App\Models\DeliveryMan;
use App\Models\DeliveryManTransaction;
use App\Services\DeliveryManBalanceService;
use App\Services\DeliveryManWalletService;
use App\Services\Marketplace\AccountInTheGrant;
use App\Services\Money\TheStoresExchangeRate;
use App\Utils\BackEndHelper;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DeliveryManCashCollectController extends Controller
{

    public function list(Request $request, $id, DeliveryManBalanceService $balances, AccountInTheGrant $account): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page. `nullable` and not `required`: this route has never asked for either field, and
            // ->paginate(null, ..., null) is fifteen rows of page one, so requiring them would refuse a call that works today.
            // Unbounded, a word was a TypeError and a size below zero a bare OFFSET no engine parses (PagedList).
            'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;
        $deliveryMan = DeliveryMan::with(['wallet', 'transactions' => function ($query) {
            return $query->where(['transaction_type' => 'cash_in_hand']);
        }])->where('seller_id', $seller->id)->find($id);
        if (!$deliveryMan) {
            return response()->json(['message' => translate('invalid_deliveryman!')], 403);
        }

        $transactions = $account
            ->namingACurrency(rows: DeliveryManTransaction::where(['delivery_man_id' => $deliveryMan['id'], 'transaction_type' => 'cash_in_hand']), sellerId: $seller->id)
            ->latest()
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data = array();
        $data['total_size'] = $transactions->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['collected_cash'] = $transactions->items();
        $data += $balances->forAnApp(deliveryManId: $deliveryMan['id'], only: $account->currencies(sellerId: $seller->id));

        return response()->json($data, 200);
    }

    /**
     * The shop takes cash one of its delivery men is holding, through the seller app.
     *
     * The ledger row used to be written before the balance it belongs to, outside any transaction and with nothing holding the wallet, so
     * two collections at once wrote two rows against one hand-over while the balance fell once -- and when the save failed, this endpoint
     * answered `amount_receive_failed` with the row standing. {@see DeliveryManWalletService::collect()} writes the row and the balance
     * together under the wallet's own row lock, asks there whether the delivery man works for this shop, and the courier is told only once
     * the cash has moved.
     *
     * The seller types the figure in the money they see; `cash_in_hand` is kept in the base money, which is what every credit of it adds
     * (the order's stored `order_amount`). Converted once here so that the guard, the ledger row and the debit cannot drift into different
     * units, which is how the debit came to move the typed figure against a base-money balance. An amount of another currency is that currency's
     * own and is not converted.
     */
    public function cash_receive(Request $request, DeliveryManWalletService $walletService, AccountInTheGrant $account): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|gt:0',
            'deliveryman_id' => 'required|integer',
            'currency_code' => 'nullable|string|max:8',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        if (!$account->mayMoveTheMoneyOfARider(currencyCode: $request->input('currency_code'), sellerId: $request->seller->id)) {
            return response()->json(['message' => translate('this_action_covers_every_market_of_the_shop_and_your_account_does_not')], 403);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $deliveryManId = $request->deliveryman_id;
        $currencyCode = $request->input('currency_code');
        $received = withinTheCurrencyOf(
            currencyCode: $currencyCode,
            callback: static fn (): float|int => BackEndHelper::currency_to_usd($request->input('amount')),
        );

        $collection = $walletService->collect(
            deliveryManId: $deliveryManId,
            collectedBy: 'seller',
            collectorId: $request->seller->id,
            forSellerId: $request->seller->id,
            amountInBaseMoney: $received,
            currencyCode: $currencyCode,
        );

        if ($collection === CourierCashCollection::NameTheCurrency) {
            return response()->json([
                'message' => translate('this_delivery_man_holds_cash_of_another_currency_choose_which_one_is_handed_over'),
            ], 403);
        }

        if (!$collection->wasCollected()) {
            return response()->json(['message' => translate('receive_amount_can_not_be_more_than_cash_in_hand!')], 403);
        }

        $deliveryMan = DeliveryMan::query()->find($deliveryManId);
        if (!empty($deliveryMan?->fcm_token) && app(DeliveryManBalanceService::class)->isKeptPerCurrency()) {
            CashCollectEvent::dispatch(
                'cash_collect_by_seller_message',
                'delivery_man',
                $deliveryMan->app_language ?? getDefaultLanguage(),
                $received,
                $deliveryMan->fcm_token,
                $currencyCode,
            );
        } elseif (!empty($deliveryMan?->fcm_token)) {
            $message = Helpers::push_notificatoin_message('cash_collect_by_seller_message', 'delivery_man', $deliveryMan->app_language ?? Helpers::default_lang());
            if ($message != null) {
                Helpers::send_push_notif_to_device($deliveryMan->fcm_token, [
                    'title' => BackEndHelper::set_symbol($received) . ' ' . translate('_cash_deposit'),
                    'description' => $message,
                    'image' => '',
                    'type' => 'notification',
                ]);
            }
        }

        return response()->json(['message' => translate('amount_receive_successfully!')], 200);
    }
}
