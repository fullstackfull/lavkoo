<?php

namespace App\Http\Controllers\RestAPI\v2\delivery_man;

use App\Enums\PagedList;
use App\Enums\Wallet\CourierWithdrawalFiling;
use App\Http\Controllers\Controller;
use App\Models\WithdrawRequest;
use App\Services\DeliveryManWithdrawService;
use App\Utils\Helpers;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WithdrawController extends Controller
{
    /**
     * The amount a delivery man asks to be paid is reserved against their wallet, or nothing is written.
     *
     * The balance was read here, checked here and the request inserted here before `pending_withdraw` was touched, so two requests at
     * once reserved one balance twice. {@see DeliveryManWithdrawService::file()} does the whole of it inside one transaction with the
     * wallet row locked, and says which refusal to send; this controller only answers, and keeps both of the app's own messages.
     */
    public function sendWithdrawRequest(Request $request, DeliveryManWithdrawService $withdrawService): JsonResponse
    {
        $deliveryMan = $request->delivery_man;

        $filing = $withdrawService->file(
            deliveryManId: $deliveryMan['id'],
            parentId: $deliveryMan->seller_id,
            amount: $request['amount'],
            note: $request['note'],
            currencyCode: is_string($request['currency_code']) ? $request['currency_code'] : null,
        );

        if ($filing->wasFiled()) {
            return response()->json(['message' => translate('Withdraw_request_sent_successfully!')], 200);
        }

        return response()->json(['message' => translate(match ($filing) {
            CourierWithdrawalFiling::BalanceDoesNotCover => 'withdraw_request_amount_can_not_be_more_than_withdrawable_balance',
            CourierWithdrawalFiling::NameTheCurrency => 'your_earnings_are_in_another_currency_choose_which_one_to_withdraw',
            default => 'Invalid_withdraw_request',
        })], 403);
    }

    public function getWithdrawListByApproved(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page: PagedList::SIZE_RULES and PagedList::PAGE_RULES. Asked for alone, both reach
            // ->paginate() unchecked, where a word is a TypeError and a page size below zero is a bare OFFSET no engine parses.
            'offset' => PagedList::PAGE_RULES,
            'limit' => PagedList::SIZE_RULES,
            'type' => 'required|in:withdrawn,pending',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        $delivery_man = $request['delivery_man'];
        $approved = $request->type == 'withdrawn' ? 1 : 0;

        $withdraw = WithdrawRequest::where(['delivery_man_id' => $delivery_man->id, 'approved' => $approved]);

        if (isset($request->start_date) && isset($request->end_date)) {
            $start_date = Carbon::parse($request['start_date'])->format('Y-m-d 00:00:00');
            $end_data = Carbon::parse($request['end_date'])->format('Y-m-d 23:59:59');
            $withdraw->whereBetween('created_at', [$start_date, $end_data]);
        }
        $withdraws = $withdraw->latest()->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data['total_size'] = $withdraws->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['withdraws'] = $withdraws->items();
        return response()->json($data, 200);
    }
}
