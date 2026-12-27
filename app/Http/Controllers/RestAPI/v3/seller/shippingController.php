<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategoryShippingCost;
use App\Models\ShippingType;
use App\Traits\SellerOwnedRecords;
use App\Utils\Convert;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Money\TheStoresExchangeRate;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;


class shippingController extends Controller
{
    use SellerOwnedRecords;

    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    public function get_shipping_type(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $shippingMethod = getWebConfig(name: 'shipping_method');

        $seller_shipping = ShippingType::where('seller_id', $seller['id'])->first();

        $shippingType = isset($seller_shipping) == true ? $seller_shipping->shipping_type : 'order_wise';

        return response()->json([
            'type' => $shippingType
        ]);

    }

    public function selected_shipping_type(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $seller_id = $seller['id'];

        $seller_shipping = ShippingType::where('seller_id', $seller_id)->first();

        if (isset($seller_shipping)) {

            $seller_shipping->shipping_type = $request->shipping_type;
            $seller_shipping->save();
        } else {
            $new_shipping_type = new ShippingType;
            $new_shipping_type->seller_id = $seller_id;
            $new_shipping_type->shipping_type = $request->shipping_type;
            $new_shipping_type->save();

        }

        return response()->json([
            'message' => translate('successfully_updated')
        ]);
    }

    public function all_category_cost(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $allCategoryIds = Category::where(['position' => 0])->pluck('id')->toArray();
        // A shop that works in another market than the home one is shown its own rows only, so the rows made for it here name that market.
        $market = $this->marketOfTheCategoryCosts();
        $categoryShippingCostIds = CategoryShippingCost::where('seller_id', $seller['id'])
            ->when($market !== null, static fn ($costs) => $costs->where(StorefrontMarketRows::COLUMN, $market))
            ->pluck('category_id')->toArray();
        if (isset($allCategoryIds)) {
            foreach ($allCategoryIds as $id) {
                if (!in_array($id, $categoryShippingCostIds)) {
                    $newCategoryShippingCost = new CategoryShippingCost;
                    $newCategoryShippingCost->seller_id = $seller['id'];
                    $newCategoryShippingCost->category_id = $id;
                    $newCategoryShippingCost->cost = 0;
                    if ($market !== null) {
                        $newCategoryShippingCost->setAttribute(StorefrontMarketRows::COLUMN, $market);
                    }
                    $newCategoryShippingCost->save();
                }
            }
        }
        $allCategoryShippingCost = $this->markets->narrowRowsOfAMarketOrTheDefault(CategoryShippingCost::with('category'))
            ->where('seller_id', $seller['id'])
            ->when($this->markets->workingMarket() !== null, static fn ($costs) => $market === null
                ? $costs->where(static fn ($home) => $home->whereNull(StorefrontMarketRows::COLUMN)->orWhere(StorefrontMarketRows::COLUMN, StorefrontResolver::fromConfig()->defaultCountry()))
                : $costs->where(StorefrontMarketRows::COLUMN, $market))
            ->whereHas('category')
            ->get();
        return response()->json([
            'all_category_shipping_cost' => $allCategoryShippingCost
        ]);
    }

    /** The market the category costs of this request are kept under, or null where they are the unmarked ones of the home market. */
    private function marketOfTheCategoryCosts(): ?string
    {
        $market = $this->markets->marketOfANewRow();

        return $market === null || $market === StorefrontResolver::fromConfig()->defaultCountry() || !Schema::hasColumn('category_shipping_costs', StorefrontMarketRows::COLUMN)
            ? null
            : $market;
    }

    public function set_category_cost(Request $request):JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'ids' => ['required', 'array'],
            'cost' => ['required', 'array'],
            'multiply_qty' => ['required', 'array'],
            // The figure is money, and this route asked only that the field be there: CategoryShippingCost::COST_RULES. `array` is part of
            // the check -- without it the element rules match nothing and `$request->cost[$key]` reads a scalar "50" as its first character.
            'cost.*' => CategoryShippingCost::COST_RULES,
            'multiply_qty.*' => CategoryShippingCost::MULTIPLY_QUANTITY_RULES,
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }
        if (isset($request->ids)) {
            $categoryShippingCosts = $this->markets->narrowRowsOfAMarketOrTheDefault(CategoryShippingCost::where('seller_id', $request->seller['id']))
                ->whereIn('id', $request->ids)->get()->keyBy('id');
            if ($categoryShippingCosts->count() < count(array_unique($request->ids))) {
                return $this->recordNotFound(code: 'category_shipping_cost', message: 'category_shipping_cost_not_found');
            }

            foreach ($request->ids as $key => $id) {

                $category_shipping_cost = $categoryShippingCosts[$id];
                $category_shipping_cost->cost = Convert::usd($request->cost[$key]);
                $category_shipping_cost->multiply_qty = $request->multiply_qty[$key];
                $category_shipping_cost->save();
            }
        }

        return response()->json([
            'success' => translate('successfully_updated')
        ]);

    }
}
