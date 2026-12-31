<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Enums\PagedList;
use App\Enums\Wallet\MarketBalanceKind;
use App\Http\Controllers\Controller;
use App\Jobs\SendEmailJob;
use App\Mail\AddFundToWallet;
use App\Models\LoyaltyPointTransaction;
use App\Services\Loyalty\PointsToWalletConversion;
use App\Services\Storefront\LedgerOrigin;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use App\Services\Wallet\MarketBalanceReader;

class UserLoyaltyController extends Controller
{
    public function list(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page: PagedList::SIZE_RULES and PagedList::PAGE_RULES. Asked for alone, both reach
            // ->paginate() unchecked, where a word is a TypeError and a page size below zero is a bare OFFSET no engine parses.
            'limit' => PagedList::SIZE_RULES,
            'offset' => PagedList::PAGE_RULES,
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');
        if ($loyaltyPointStatus == 1) {
            $user = $request->user();

            $transactionTypes = json_decode($request['transaction_types'] ?? '', true) ?? [];
            if (request()->has('start_date') && request()->has('end_date') && !checkDateFormatInMDY($request['start_date']) && !checkDateFormatInMDY($request['end_date'])) {
                $startDate = Carbon::createFromFormat('m/d/Y h:i:s a', $request['start_date'])->format('Y-m-d') . ' 00:00:00';
                $endDate = Carbon::createFromFormat('m/d/Y h:i:s a', $request['end_date'])->format('Y-m-d') . ' 23:59:59';
            } else {
                $startDate = '';
                $endDate = '';
            }
            // The same switch as the points above (E-04).
            $loyaltyPointList = app(MarketBalanceReader::class)->onlyTheMarketsRows(
                LoyaltyPointTransaction::where('user_id', $user->id),
                MarketBalanceKind::Loyalty,
            )
                ->when($request->has('filter_by') && in_array($request['filter_by'], ['debit', 'credit']), function ($query) use ($request) {
                    $query->when($request['filter_by'] == 'debit', function ($query) {
                        $query->where('debit', '!=', 0);
                    })->when($request['filter_by'] == 'credit', function ($query) {
                        $query->where('debit', '=', 0);
                    });
                })
                ->when(!empty($startDate) && !empty($endDate), function ($query) use ($startDate, $endDate) {
                    return $query->whereBetween('created_at', [$startDate, $endDate]);
                })
                ->when(!empty($transactionTypes) && !in_array('all', $transactionTypes), function ($query) use ($transactionTypes) {
                    return $query->whereIn('transaction_type', $transactionTypes);
                })
                ->latest()
                ->paginate($request['limit'], ['*'], 'page', $request['offset']);

            return response()->json([
                'limit' => (integer)$request['limit'],
                'offset' => (integer)$request['offset'],
                // The points of the market the app names with its storefront header; the one balance the customer's row holds for a
                // market that has not been switched over, and for a request that names none (E-01).
                'total_loyalty_point' => app(MarketBalanceReader::class)->points($user),
                'total_size' => $loyaltyPointList->total(),
                'loyalty_point_list' => $loyaltyPointList->items(),
                'filter_by' => $request['filter_by'],
                'start_date' => $request['start_date'],
                'end_date' => $request['end_date'],
                'transaction_types' => (array)$transactionTypes,
            ], 200);
        } else {
            return response()->json(['message' => translate('access_Denied')], 422);
        }
    }

    public function loyalty_exchange_currency(Request $request, PointsToWalletConversion $pointsToWallet): JsonResponse
    {
        $walletStatus = getWebConfig(name: 'wallet_status');
        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');

        if ($walletStatus != 1 || $loyaltyPointStatus != 1) {
            return response()->json([
                'message' => translate('transfer_loyalty_point_to_currency_is_not_possible_at_this_moment!')
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'point' => 'required|integer|min:1'
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $user = $request->user();
        // The second half is judged against the points of the market this conversion is being made in (E-01).
        if ($request['point'] < (int)getWebConfig(name: 'loyalty_point_minimum_point') || $request['point'] > app(MarketBalanceReader::class)->points($user)) {
            return response()->json([
                'message' => translate('insufficient_point!')
            ], 422);
        }

        $walletTransaction = $pointsToWallet->convert(
            customerId: $user->id,
            points: $request['point'],
            creditWallet: fn (LedgerOrigin $conversion) => CustomerManager::create_wallet_transaction($user->id, $request['point'], 'loyalty_point', 'point_to_wallet', origin: $conversion),
        );
        if ($walletTransaction === false) {
            return response()->json([
                'message' => translate('insufficient_point!')
            ], 422);
        }

        try {
            SendEmailJob::dispatch(mailTo: $user['email'], data: new AddFundToWallet($walletTransaction), language: getDefaultLanguage())->afterCommit();
        } catch (\Exception $ex) {
        }

        return response()->json([
            'message' => translate('point_to_wallet_transfer_successfully!')
        ], 200);
    }
}
