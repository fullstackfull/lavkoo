<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Enums\PagedList;
use App\Events\WithdrawStatusUpdateEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\v3\DeliveryManWithdrawDecisionRequest;
use App\Models\DeliverymanWallet;
use App\Models\WithdrawRequest;
use App\Services\DeliveryManWalletService;
use App\Services\DeliveryManWithdrawService;
use App\Services\Marketplace\AccountInTheGrant;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DeliverymanWithdrawController extends Controller
{
    public function __construct(private readonly AccountInTheGrant $account)
    {
    }

    public function list(Request $request): JsonResponse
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
        $status = null;
        if($request->status == 'approved'){
            $status = 1;
        }elseif($request->status == 'denied'){
            $status = 2;
        }elseif($request->status == 'pending'){
            $status = '0';
        }

        $withdraws = $this->account->namingACurrency(rows: WithdrawRequest::with(['deliveryMan'])->where('seller_id', $seller->id), sellerId: $seller->id)
            ->whereNotNull('delivery_man_id')
            ->when($request->status == 'all', function ($query) {
                return $query;
            })
            ->when($status!=null, function ($query) use($status){
                return $query->where('approved', $status);
            })
            ->latest()
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data = array();
        $data['total_size'] = $withdraws->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['withdraws'] = $withdraws->items();
        return response()->json($data, 200);
    }

    public function details(Request $request, $id): JsonResponse
    {
        $seller = $request->seller;
        $details = $this->account
            ->namingACurrency(rows: WithdrawRequest::with(['deliveryMan'])->where('delivery_man_id', '<>', null)->where(['seller_id' => $seller->id]), sellerId: $seller->id)
            ->find($id);

        return response()->json(['details'=>$details], 200);
    }

    /**
     * The seller app's decision on one of its delivery men's withdrawal requests, settled once.
     *
     * This is the THIRD screen that decides this money -- the admin panel and the vendor panel are the other two -- and the only one
     * that still worked out the wallet's new totals from a read of its own, outside any transaction, and wrote them back without
     * asking whether the request was still pending. So a decision posted twice moved the money twice: `total_withdraw` grew, the
     * reservation went negative and an approval took the amount out of the balance again for one payout. The request is also the
     * seller's own money when it carries no delivery man, and nothing here said it had to be a courier's.
     *
     * {@see DeliveryManWithdrawService::settle()} is what the other two screens ask: the request's row is the gate, claimed WHERE it
     * is still pending, and the wallet is read under its own lock inside the transaction that writes it. The courier is told only
     * once the decision is written, because a push is not reversible.
     */
    public function status_update(DeliveryManWithdrawDecisionRequest $request, DeliveryManWithdrawService $withdrawService, DeliveryManWalletService $walletService): JsonResponse
    {
        $withdraw = $this->account
            ->namingACurrency(rows: WithdrawRequest::with(['deliveryMan'])->where('seller_id', $request->seller->id)->whereNotNull('delivery_man_id'), sellerId: $request->seller->id)
            ->find($request['id']);

        if (!$withdraw) {
            return response()->json(['message' => translate('Invalid_withdraw!')], 403);
        }

        if (!$this->account->mayMoveTheMoneyOfARider(currencyCode: $withdraw['currency_code'], sellerId: $request->seller->id)) {
            return response()->json(['message' => translate('this_action_covers_every_market_of_the_shop_and_your_account_does_not')], 403);
        }

        // A delivery man who has never been paid has no wallet row yet, and the decision moves one: it is made here so the settlement
        // finds a row to lock, which is how the admin screen does it. The settlement re-reads it under that lock.
        DeliverymanWallet::query()->firstOrCreate(
            ['delivery_man_id' => $withdraw['delivery_man_id']],
            $walletService->getDeliveryManData(id: $withdraw['delivery_man_id'], deliverymanCharge: 0, cashInHand: 0),
        );

        if (!$withdrawService->settle(request: $request, withdraw: $withdraw)) {
            return response()->json(['message' => translate('this_withdraw_request_has_already_been_processed')], 403);
        }

        if (!empty($withdraw->deliveryMan?->fcm_token)) {
            WithdrawStatusUpdateEvent::dispatch(
                'withdraw_request_status_message',
                'delivery_man',
                $withdraw->deliveryMan?->app_language ?? getDefaultLanguage(),
                $request['approved'],
                $withdraw->deliveryMan->fcm_token,
            );
        }

        return response()->json(['message' => translate($request['approved'] == 1
            ? 'Delivery_man_payment_has_been_approved_successfully'
            : 'Delivery_man_payment_request_has_been_Denied_successfully')], 200);
    }
}
