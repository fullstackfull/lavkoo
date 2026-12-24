<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\ShippingMethod;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Money\TheStoresExchangeRate;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontShippingMethods;
use App\Utils\BackEndHelper;
use App\Utils\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ShippingMethodController extends Controller
{
    public function __construct(
        private readonly SellerMarketScope $markets,
        private readonly StorefrontShippingMethods $methods,
        private readonly StorefrontCurrency $currency,
    ) {
    }

    public function store(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $validator = Validator::make($request->all(), [
            'title' => 'required|max:200',
            'duration' => 'required',
            // The same figure the panel writes, asked the same way: ShippingMethod::COST_RULES.
            'cost' => ShippingMethod::COST_RULES,
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $recordsItsMarket = $this->markets->boundGrant() === null || $this->methods->tableCarriesAMarket();
        $noMarket = $this->markets->whyItMayNotCreateInAMarket(
            whenSeveralAndNoneNamed: 'name_the_market_this_belongs_to_your_account_works_in_more_than_one',
            theRowRecordsItsMarket: $recordsItsMarket,
        );
        if ($noMarket !== null) {
            return response()->json(['message' => SellerMarketScope::refusalInWords($noMarket)], 403);
        }

        $market = $this->markets->marketOfANewRow();

        DB::table('shipping_methods')->insert([
            'creator_id' => $seller['id'],
            'creator_type' => 'seller',
            'title' => $request['title'],
            'duration' => $request['duration'],
            'cost' => $this->costAsStored(typed: $request['cost'], market: $market),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now()
        ] + ($market === null || !$this->methods->tableCarriesAMarket() ? [] : [StorefrontShippingMethods::COLUMN => $market]));

        return response()->json(['message' => translate('successfully_added')], 200);
    }

    public function list(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $shipping_method = $this->ownMethods(sellerId: $seller['id'])->get();

        return response()->json($shipping_method, 200);
    }

    public function status_update(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'status' => 'required|in:1,0',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        $this->ownMethods(sellerId: $seller['id'])->whereKey($request['id'])->update([
            'status' => $request['status']
        ]);

        return response()->json(['message' => translate('successfully_status_updated')], 200);
    }

    public function edit(Request $request, $id):JsonResponse
    {
        $seller = $request->seller;
        $method = $this->ownMethods(sellerId: $seller['id'])->whereKey($id)->first();
        if (isset($method)) {
            return response()->json($method, 200);
        }

        return response()->json(['message' => translate('data_not_found')], 200);
    }

    public function update(Request $request, $id):JsonResponse
    {
        $seller = $request->seller;
        $validator = Validator::make($request->all(), [
            'title' => 'required|max:200',
            'duration' => 'required',
            // The same figure the panel writes, asked the same way: ShippingMethod::COST_RULES.
            'cost' => ShippingMethod::COST_RULES,
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $market = $this->currency->isEnabled() && $this->methods->tableCarriesAMarket()
            ? $this->ownMethods(sellerId: $seller['id'])->whereKey($id)->value(StorefrontShippingMethods::COLUMN)
            : null;

        $this->ownMethods(sellerId: $seller['id'])->whereKey($id)->update([
            'title' => $request['title'],
            'duration' => $request['duration'],
            'cost' => $this->costAsStored(typed: $request['cost'], market: $market),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now()
        ]);

        return response()->json(['message' => translate('successfully_updated')], 200);
    }

    public function delete(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $this->ownMethods(sellerId: $seller['id'])->whereKey($request->id)->delete();

        return response()->json(['message' => translate('successfully_deleted')], 200);
    }

    /**
     * The shop's own methods, inside the markets the request was granted: a method that names no market is the default store's.
     *
     * @return Builder<ShippingMethod>
     */
    private function ownMethods(int|string $sellerId): Builder
    {
        return $this->markets->narrowRowsOfAMarketOrTheDefault(ShippingMethod::query()->where(['creator_id' => $sellerId, 'creator_type' => 'seller']));
    }

    /** The cost as the row keeps it, in the money of the market the method is for. */
    private function costAsStored(mixed $typed, ?string $market): mixed
    {
        return $this->currency->within(country: $market, callback: static fn (): mixed => BackEndHelper::currency_to_usd($typed));
    }
}
