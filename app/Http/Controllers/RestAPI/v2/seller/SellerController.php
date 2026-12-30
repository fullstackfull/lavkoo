<?php

namespace App\Http\Controllers\RestAPI\v2\seller;

use App\Models\Shop;
use App\Models\Review;
use App\Models\Seller;
use App\Services\Marketplace\SellerDevices;
use App\Services\Money\WhatABalanceIsCountedIn;
use App\Services\WithdrawRequestService;
use App\Utils\Helpers;
use App\Models\Product;
use App\Models\DeliveryMan;
use App\Utils\ImageManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use App\Models\SellerWallet;
use App\Utils\BackEndHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Models\WithdrawRequest;
use App\Models\OrderTransaction;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Services\Identity\ANewPassword;
use App\Services\Identity\ProofBeforeAWeightyChange;
use App\Traits\ClosesASellerAccountOnlyWhenNothingIsOutstanding;
use App\Traits\SellerOwnedRecords;
use Illuminate\Support\Facades\Validator;

class SellerController extends Controller
{
    use ClosesASellerAccountOnlyWhenNothingIsOutstanding, SellerOwnedRecords;

    public function shop_info(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
            $product_ids = Product::where(['user_id' => $seller['id'], 'added_by' => 'seller'])->pluck('id')->toArray();
            $shop = Shop::where(['seller_id' => $seller['id']])->first();
            $shop['rating'] = round(Review::whereIn('product_id', $product_ids)->avg('rating'), 3);
            $shop['rating_count'] = Review::whereIn('product_id', $product_ids)->count();
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        return response()->json($shop, 200);
    }

    public function seller_delivery_man(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
            $delivery_men = DeliveryMan::where(['seller_id' => $seller['id']])->get();
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        return response()->json($delivery_men, 200);
    }

    public function shop_product_reviews(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
            $product_ids = Product::where(['user_id' => $seller['id'], 'added_by' => 'seller'])->pluck('id')->toArray();
            $reviews = Review::whereIn('product_id', $product_ids)->with(['product', 'customer'])->get();
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        return response()->json($reviews, 200);
    }

    public function shop_product_reviews_status(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $reviews = Review::whereHas('product', fn ($query) => $query->ofSeller(sellerId: $data['data']['id']))->find($request->id);
            if (!$reviews) {
                return $this->recordNotFound(code: 'review', message: 'review_not_found');
            }
            $reviews->status = $request->status;
            $reviews->save();
            return response()->json(['message'=>translate('status_updated_successfully')],200);
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }
    }

    public function seller_info(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $profile = Seller::with(['wallet'])->withCount(['product', 'orders' => fn ($query) => $query->where('seller_is', 'seller')])->where(['id' => $seller['id']])->first();

        return response()->json($profile?->makeVisible(Seller::OWNER_ONLY_ATTRIBUTES), 200);
    }

    public function shop_info_update(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $old_image = Shop::where(['seller_id' => $seller['id']])->first()->image;
        $image = $request->file('image');
        if ($image != null) {
            $imageName = ImageManager::update('shop/', $old_image, 'webp', $request->file('image'));
        } else {
            $imageName = $old_image;
        }

        Shop::where(['seller_id' => $seller['id']])->update([
            'name' => $request['name'],
            'address' => $request['address'],
            'contact' => $request['contact'],
            'image' => $imageName,
            'updated_at' => now()
        ]);

        return response()->json(translate('Shop_info_updated_successfully'), 200);
    }

    public function seller_info_update(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $current = Seller::query()->findOrFail($seller['id']);
        if ($request['password'] != null && app(ProofBeforeAWeightyChange::class)->isMissingForSeller(seller: $current, request: $request)) {
            return response()->json(app(ProofBeforeAWeightyChange::class)->answerFor(person: $current), 403);
        }

        $old_image = Seller::where(['id' => $seller['id']])->first()->image;
        $image = $request->file('image');
        if ($image != null) {
            $imageName = ImageManager::update('seller/', $old_image, 'webp', $request->file('image'));
        } else {
            $imageName = $old_image;
        }

        Seller::where(['id' => $seller['id']])->update([
            'f_name' => $request['f_name'],
            'l_name' => $request['l_name'],
            'bank_name' => $request['bank_name'],
            'branch' => $request['branch'],
            'account_no' => $request['account_no'],
            'holder_name' => $request['holder_name'],
            'phone'=> $request['phone'],
            'password' => $request['password'] != null ? bcrypt($request['password']) : Seller::where(['id' => $seller['id']])->first()->password,
            'image' => $imageName,
            'updated_at' => now()
        ]);

        if ($request['password'] != null) {
            app(ANewPassword::class)->ofSeller(id: $seller['id']);
            app(SellerDevices::class)->letGoOfThePerson(sellerId: (int) $seller['id'], staffId: null);
        }

        return response()->json(translate('Info updated successfully!'), 200);
    }

    public function withdraw_request(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }
        if($seller->account_no==null || $seller->bank_name==null)
        {
            return response()->json(['message'=>translate('Update your bank info first')], 202);
        }

        // Same anti-takeover controls the ledger payout path and the v3 seller app enforce, so the
        // legacy app cannot bypass them: bank-change cooling window and the KYC-for-payout gate.
        $country = app(\App\Services\Marketplace\PayoutService::class)->countryOfAnOldWithdrawal(sellerId: $seller['id']);
        if (app(\App\Services\Marketplace\PayoutService::class)->isInCoolingPeriod(sellerId: $seller['id'], country: $country)) {
            return response()->json(['message' => translate('bank_details_recently_changed_payouts_are_temporarily_paused')], 403);
        }
        if (!app(\App\Services\Marketplace\SellerVerificationService::class)->isPayoutEligible(sellerId: $seller['id'], country: $country)) {
            return response()->json(['message' => translate('kyc_verification_required')], 403);
        }
        if (($closed = app(\App\Services\Marketplace\PayoutService::class)->whyTheOldWithdrawalIsClosed(sellerId: $seller['id'])) !== null) {
            return response()->json(['message' => $closed], 403);
        }

        // The wallet is held while its balance is asked and lowered, as the newer app and the panel hold it, so what is filed never comes to more than the shop has.
        $isFiled = DB::transaction(static function () use ($seller, $request): bool {
            $wallet = SellerWallet::where('seller_id', $seller['id'])->lockForUpdate()->first();
            $amountInWalletCurrency = app(WithdrawRequestService::class)->getWithdrawAmountInWalletCurrency(requestedAmount: $request['amount']);
            if (is_null($amountInWalletCurrency) || !(($wallet->total_earning) >= $amountInWalletCurrency && $request['amount'] > 0)) {
                return false;
            }

            $walletMoney = app(WhatABalanceIsCountedIn::class)->theWalletOfTheShop(sellerId: $seller['id']);
            DB::table('withdraw_requests')->insert([
                'seller_id' => $seller['id'],
                'amount' => $amountInWalletCurrency,
                ...app(WithdrawRequestService::class)->whatTheAmountIsIn(walletMoney: $walletMoney),
                'transaction_note' => null,
                'approved' => 0,
                'created_at' => now(),
                'updated_at' => now()
            ]);
            $wallet->total_earning -= $amountInWalletCurrency;
            $wallet->pending_withdraw += $amountInWalletCurrency;

            return $wallet->save();
        });

        return $isFiled
            ? response()->json(translate('Withdraw request sent successfully!'), 200)
            : response()->json(['message' => translate('invalid_withdraw_request')], 400);
    }

    public function close_withdraw_request(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $withdraw_request = WithdrawRequest::ofSeller(sellerId: $seller['id'])->find($request['id']);

        if (isset($withdraw_request) && $withdraw_request->approved == 0) {
            $isClosed = DB::transaction(function () use ($withdraw_request, $seller) {
                $wallet = SellerWallet::where('seller_id', $seller['id'])->lockForUpdate()->first();
                $pendingRequest = WithdrawRequest::where(['id' => $withdraw_request['id'], 'seller_id' => $seller['id'], 'approved' => 0])->lockForUpdate()->first();
                if (!$pendingRequest) {
                    return false;
                }
                $deletedRows = WithdrawRequest::where(['id' => $withdraw_request['id'], 'seller_id' => $seller['id'], 'approved' => 0])->delete();
                if ($deletedRows !== 1) {
                    return false;
                }
                $wallet->total_earning += $pendingRequest['amount'];
                $wallet->pending_withdraw -= $pendingRequest['amount'];
                $wallet->save();
                return true;
            });
            if ($isClosed) {
                return response()->json(translate('Withdraw_request_has_been_closed_successfully!'), 200);
            }
        }

        return response()->json(translate('Withdraw_request_is_invalid'), 400);
    }

    public function transaction(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $transaction = WithdrawRequest::where('seller_id', $seller['id'])->latest()->get();

        return response()->json($transaction, 200);
    }

    public function monthly_earning(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $from = \Carbon\Carbon::now()->startOfYear()->format('Y-m-d');
        $to = Carbon::now()->endOfYear()->format('Y-m-d H:i:s');
        $seller_data = '';
        $seller_earnings = OrderTransaction::where([
            'seller_is' => 'seller',
            'seller_id' => $seller['id'],
            'status' => 'disburse'
        ])->select(
            DB::raw('IFNULL(sum(seller_amount),0) as sums'),
            DB::raw('YEAR(created_at) year, MONTH(created_at) month')
        )->whereBetween('created_at', [$from, $to])->groupby('year', 'month')->get()->toArray();
        for ($inc = 1; $inc <= 12; $inc++) {
            $default = 0;
            foreach ($seller_earnings as $match) {
                if ($match['month'] == $inc) {
                    $default = $match['sums'];
                }
            }
            $seller_data .= $default . ',';
        }

        return response()->json($seller_data, 200);
    }

    public function monthly_commission_given(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        $from = \Carbon\Carbon::now()->startOfYear()->format('Y-m-d');
        $to = Carbon::now()->endOfYear()->format('Y-m-d H:i:s');

        $commission_data = '';
        $commission_earnings = OrderTransaction::where([
            'seller_is' => 'seller',
            'seller_id' => $seller['id'],
            'status' => 'disburse'
        ])->select(
            DB::raw('IFNULL(sum(admin_commission),0) as sums'),
            DB::raw('YEAR(created_at) year, MONTH(created_at) month')
        )->whereBetween('created_at', [$from, $to])->groupby('year', 'month')->get()->toArray();
        for ($inc = 1; $inc <= 12; $inc++) {
            $default = 0;
            foreach ($commission_earnings as $match) {
                if ($match['month'] == $inc) {
                    $default = $match['sums'];
                }
            }
            $commission_data .= $default . ',';
        }

        return response()->json($commission_data, 200);
    }

    public function update_cm_firebase_token(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'cm_firebase_token' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        $data = Helpers::get_seller_by_token($request);

        if ($data['success'] == 1) {
            $seller = $data['data'];
        } else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        DB::table('sellers')->where('id', $seller->id)->update([
            'cm_firebase_token' => $request['cm_firebase_token'],
        ]);
        app(SellerDevices::class)->registerTheOwner(
            seller: $seller,
            pushToken: (string) $request['cm_firebase_token'],
            language: App::getLocale(),
        );

        return response()->json(['message' => translate('successfully_updated')], 200);
    }

    public function account_delete(Request $request):JsonResponse
    {
        $data = Helpers::get_seller_by_token($request);
        if ($data['success'] == 1) {
            $seller = $data['data'];
        }else {
            return response()->json([
                'auth-001' => translate('Your existing session token does not authorize you any more')
            ], 401);
        }

        // The same three questions the seller app's own call asks, and the same coupon cleanup, from one place (#306). This call used to
        // resolve the token and delete: a seller could close their account with an order still on its way, with money unsettled between
        // them and a courier, and with their discounts left live for customers to keep claiming.
        $outstanding = $this->whatThisSellerMustSettleBeforeClosing(sellerId: $seller->id);

        if ($outstanding !== null) {
            return response()->json(['status' => 'error', 'key' => $outstanding['key'], 'message' => $outstanding['message']], 403);
        }

        if($seller->id){
            $this->closeTheAccountOf(seller: $seller);

            return response()->json(['message' => translate('Your_account_deleted_successfully!!')],200);

        }else{
            return response()->json(['message' =>'access_denied!!'],403);
        }
    }
}
