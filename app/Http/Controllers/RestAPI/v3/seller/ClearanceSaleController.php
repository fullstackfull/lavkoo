<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\StockClearanceProductRepositoryInterface;
use App\Contracts\Repositories\StockClearanceSetupRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockClearanceSetup;
use App\Services\Catalogue\ProductMoneyUnit;
use App\Services\ClearanceSaleService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\ProductService;
use App\Services\StockClearanceProductService;
use App\Traits\SellerOwnedRecords;
use App\Utils\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClearanceSaleController extends Controller
{
    use SellerOwnedRecords;

    public function __construct(
        private readonly StockClearanceProductRepositoryInterface $stockClearanceProductRepo,
        private readonly ProductRepositoryInterface               $productRepo,
        private readonly StockClearanceProductService             $stockClearanceProductService,
        private readonly StockClearanceSetupRepositoryInterface   $stockClearanceSetupRepo,
        private readonly ClearanceSaleService                     $clearanceSaleService,
        private readonly ProductService                           $productService,
        private readonly SellerMarketScope                        $markets,
        private readonly ProductMoneyUnit                         $moneyUnit,
    )
    {
    }

    public function list(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $stockClearanceProducts = $this->stockClearanceProductRepo->getListWhere(
            // A clearance row carries no market of its own -- it belongs to the market its product does -- so the bound of
            // this request arrives as the product ids of the market it works in, and as no clause at all while it is not narrowed
            // (K-09). Without it a token granted one market read the whole shop's clearance list.
            filters: [
                'added_by' => 'vendor',
                'user_id' => $seller->id,
                'product_ids' => $this->markets->productIdsInTheWorkingMarket(sellerId: $seller->id),
            ],
            relations: ['product' => function ($query) {
                return $query->with(['brand', 'category', 'seller.shop', 'clearanceSale' => function ($query) {
                    return $query;
                }]);
            }],
            // `int|string $dataLimit` is not nullable and `getWebConfig()` answers null for a setting never written, so this
            // was a TypeError on a shop that has not configured a page size (PagedList). The page was not passed at all, and
            // the seller app sends it as `offset` (`clearance_sale_repository.dart`: `?limit=10&offset=$offset`), which
            // Laravel's own resolver does not read: every scroll was answered page 1.
            dataLimit: PagedList::sizeOrTheShopsDefault($request['limit']),
            offset: PagedList::pageCountedFromOne($request['offset']),
        );

        $stockClearanceProducts->map(function ($item) {
            // A fixed discount is an amount of the product it is taken off, so the row says whose money that is, and the product beside it too.
            $unit = $this->moneyUnit->forTheApp(product: $item->product);
            $item->forceFill($unit);
            $item->product?->forceFill($unit);
            $item->product = Helpers::product_data_formatting($item['product'], false);
        });

        return response()->json([
            'total_size' => $stockClearanceProducts->total(),
            'limit' => PagedList::sizeOrTheShopsDefault($request['limit']),
            'offset' => PagedList::pageCountedFromOne($request['offset']),
            'products' => $stockClearanceProducts->items()
        ], 200);
    }

    public function addClearanceProduct(Request $request): JsonResponse
    {
        $request->validate(['products' => 'required|array', 'products.*.id' => 'required|integer']);

        $seller = $request['seller'];
        $condition = [];
        $productIds = [];
        $requestData = [];

        $currencies = [];
        foreach ($request['products'] as $product) {
            $productIds[] = $product['id'];
            $currencies[$product['id']] = $product['currency'] ?? null;
            $requestData['discount_amount'][$product['id']] = $product['discount_amount'];
            $requestData['discount_type'][$product['id']] = $product['discount_type'];
        }

        $clearanceProductLists = $this->productRepo->getListWhere(
            filters: [
                'productIds' => $productIds,
                'added_by' => 'seller',
                'seller_id' => $seller->id,
            ],
            relations: ['seller.shop'],
            dataLimit: 'all'
        );
        if ($clearanceProductLists->count() < count(array_unique($productIds))) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }

        // The read above asks whose shop the product is in, which is not whose market (K-09): a token granted Saudi alone
        // could put a Kuwaiti product of its own shop on clearance, and that writes a price. The answer is the one the shop
        // check gives, so a product outside the grant is indistinguishable from one that is not there.
        if ($this->markets->anyProductOutsideTheGrant($productIds)) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }

        $clearanceConfig = $this->stockClearanceSetupRepo->getFirstWhere(params: ['setup_by' => 'vendor', 'user_id' => $seller->id]);
        if ($clearanceConfig) {
            foreach ($clearanceProductLists as $key => $clearanceProductList) {
                $stockClearanceProduct = $this->stockClearanceProductRepo->getFirstWhere(params: ['product_id' => $clearanceProductList->id]);
                if (!$stockClearanceProduct) {
                    $refusal = $clearanceConfig->discount_type === 'flat' ? null : $this->refusalOfAnAmountIn(
                        currency: $currencies[$clearanceProductList->id],
                        discountType: $requestData['discount_type'][$clearanceProductList->id],
                        product: $clearanceProductList,
                    );
                    if ($refusal !== null) {
                        return $refusal;
                    }
                    $condition = $this->stockClearanceProductService->checkAddConditions(request: $requestData, product: $clearanceProductList, config: $clearanceConfig);
                    if (!$condition['status']) {
                        return response()->json([
                            'status' => $condition['status'],
                            'message' => $condition['message']
                        ], 200);
                    }
                }
            }

            foreach ($clearanceProductLists as $key => $clearanceProductList) {
                $stockClearanceProduct = $this->stockClearanceProductRepo->getFirstWhere(params: ['product_id' => $clearanceProductList->id]);
                $condition = $this->stockClearanceProductService->checkAddConditions(request: $requestData, product: $clearanceProductList, config: $clearanceConfig);
                if (!$stockClearanceProduct && $condition['status']) {
                    $dataArray = [
                        'added_by' => 'vendor',
                        'user_id' => $seller->id,
                        'shop_id' => $clearanceProductList?->seller->shop?->id,
                        'is_active' => 1,
                        'setup_id' => $clearanceConfig['id'],
                        'product_id' => $clearanceProductList->id,
                        'discount_type' => $clearanceConfig->discount_type == 'flat' ? 'percentage' : $requestData['discount_type'][$clearanceProductList->id],
                        'discount_amount' => $clearanceConfig->discount_type == 'flat'
                            ? $clearanceConfig->discount_amount
                            : $this->stockClearanceProductService->discountAsStored(
                                amount: $requestData['discount_amount'][$clearanceProductList->id],
                                discountType: $requestData['discount_type'][$clearanceProductList->id],
                                product: $clearanceProductList,
                            ),
                    ];
                    $this->stockClearanceProductRepo->add(data: $dataArray);
                }
            }
        }

        return response()->json([
            'status' => $clearanceConfig && ($condition['status'] ?? false),
            'message' => $clearanceConfig ? ($condition['message'] ?? translate('Configuration_not_valid')) : translate('please_setup_the_configuration_first'),
        ], 200);
    }

    public function getConfigData(Request $request): JsonResponse
    {
        $seller = $request['seller'];
        $clearanceConfig = $this->stockClearanceSetupRepo->getFirstWhere(params: ['setup_by' => 'vendor', 'user_id' => $seller->id]);
        return response()->json($clearanceConfig, 200);
    }

    public function updateClearanceProductStatus(Request $request): JsonResponse
    {
        $stockClearanceProduct = $this->ownedClearanceProduct(request: $request, relations: ['setup']);
        if (!$stockClearanceProduct) {
            return $this->recordNotFound(code: 'clearance_product', message: 'clearance_product_not_found');
        }
        if (!$this->productService->validateStockClearanceProductDiscount(stockClearanceProduct: $stockClearanceProduct)) {
            return response()->json([
                'message' => translate('Your_products_unit_price_is_lower_then_offer_price'),
            ], 403);
        }

        $this->stockClearanceProductRepo->updateByParams(params: ['id' => $stockClearanceProduct['id']], data: ['is_active' => $request['is_active'] ?? 0]);
        $message = $request['is_active'] ? translate('your_item_status_is_active_for_clearance_sale') : translate('your_item_status_is_temporary_off_for_clearance_sale');
        return response()->json(['message' => $message], 200);
    }

    public function updateClearanceProductDiscount(Request $request): JsonResponse
    {
        $seller = $request['seller'];
        $stockClearanceProduct = $this->ownedClearanceProduct(request: $request);
        if (!$stockClearanceProduct) {
            return $this->recordNotFound(code: 'clearance_product', message: 'clearance_product_not_found');
        }

        $clearanceConfig = $this->stockClearanceSetupRepo->getFirstWhere(params: ['setup_by' => 'vendor', 'user_id' => $seller->id]);
        $product = $this->productRepo->getFirstWhere(params: ['id' => $stockClearanceProduct['product_id'], 'added_by' => 'seller', 'user_id' => $seller->id]);
        $condition = $this->stockClearanceProductService->checkConditions(request: $request, product: $product, config: $clearanceConfig);

        if ($condition['status']) {
            $refusal = $this->refusalOfAnAmountIn(currency: $request['currency'], discountType: $request['discount_type'], product: $product);
            if ($refusal !== null) {
                return $refusal;
            }

            $dataArray = [
                'discount_amount' => $this->stockClearanceProductService->discountAsStored(
                    amount: $request['discount_amount'],
                    discountType: $request['discount_type'],
                    product: $product,
                ),
                'discount_type' => $request['discount_type'],
            ];

            $this->stockClearanceProductRepo->updateByParams(params: ['id' => $stockClearanceProduct['id']], data: $dataArray);
        }
        return response()->json([
            'status' => $condition['status'],
            'message' => $condition['message']
        ]);
    }

    public function deleteClearanceProduct(Request $request): JsonResponse
    {
        $stockClearanceProduct = $this->ownedClearanceProduct(request: $request);
        if (!$stockClearanceProduct) {
            return $this->recordNotFound(code: 'clearance_product', message: 'clearance_product_not_found');
        }

        $this->stockClearanceProductRepo->delete(params: ['id' => $stockClearanceProduct['id']]);

        return response()->json([
            'message' => translate('clearance_product_removed_successfully')
        ], 200);
    }

    public function deleteAllClearanceProduct(Request $request): JsonResponse
    {
        $seller = $request->seller;
        // "Remove every clearance product" is the shop's, and a token granted one market must not take another market's rows
        // with it (K-09), nor a seller of two markets the rows of the one that is not on their screen. `product_ids` is the bound and not a column; null while the request is not narrowed, which deletes
        // exactly what it always deleted.
        $this->stockClearanceProductRepo->delete(params: [
            'added_by' => 'vendor',
            'user_id' => $seller->id,
            'product_ids' => $this->markets->productIdsInTheWorkingMarket(sellerId: $seller->id),
        ]);

        return response()->json([
            'message' => translate('all_stock_clearance_products_removed_successfully')
        ], 200);
    }

    public function updateClearanceConfigStatus(Request $request): JsonResponse
    {
        $seller = $request['seller'];
        $clearanceConfig = $this->stockClearanceSetupRepo->getFirstWhere(params: ['setup_by' => 'vendor', 'user_id' => $seller->id]);
        if ($clearanceConfig) {
            $this->stockClearanceSetupRepo->updateByParams(
                params: ['setup_by' => 'vendor', 'user_id' => $seller->id],
                data: ['is_active' => $request->get('status', 0)]
            );
            return response()->json([
                'status' => 1,
                'message' => translate('Status_updated_successfully'),
            ]);
        }
        return response()->json([
            'status' => 0,
            'message' => translate('please_setup_the_configuration_first'),
        ]);
    }

    public function updateConfigData(Request $request): JsonResponse
    {
        // The third writer of stock_clearance_setups.discount_type, and the only one that asked for nothing. The seller app sends
        // exactly the two words of StockClearanceSetup::DISCOUNT_TYPES from its own radio pair, so this bound costs the app nothing
        // and is what both panels' ClearanceSaleSetupRequest has always asked -- as is the figure's own rule beside it, which this
        // route lacked while the panels had it: the amount below goes into stock_clearance_setups.discount_amount and, under a flat
        // setup, into every clearance product's row. The rest of this route's shape is still unchecked.
        $request->validate([
            'discount_type' => ['required', Rule::in(StockClearanceSetup::DISCOUNT_TYPES)],
            'discount_amount' => ['numeric', 'min:0'],
        ]);

        $seller = $request->seller;
        $data = $this->clearanceSaleService->getConfigData(request: $request, setupBy: 'vendor', vendorId: $seller->id, shopId: $seller?->shop?->id);
        $config = $this->stockClearanceSetupRepo->updateOrCreate(params: ['setup_by' => 'vendor', 'user_id' => $seller->id], value: $data);

        if ($config['discount_type'] == 'flat') {
            $this->stockClearanceProductRepo->updateByParams(
                params: ['setup_id' => $config['id']],
                data: ['discount_type' => 'percentage', 'discount_amount' => $request['discount_amount']]
            );
        }

        return response()->json([
            'message' => translate('Setup_updated_successfully')
        ]);
    }

    /**
     * The refusal of a fixed discount in a currency that is not the product's, or null. A percentage is in no currency.
     *
     * An error answer and not this API's `status: false` beside a 200: the builds it refuses read a 200 as done, and would tell the seller that
     * the discount was saved.
     */
    private function refusalOfAnAmountIn(mixed $currency, mixed $discountType, Product $product): ?JsonResponse
    {
        $refusal = $discountType === 'flat' ? $this->moneyUnit->refusalOfAmountsSentIn(currency: $currency, product: $product) : null;

        return $refusal === null ? null : response()->json(['errors' => [['code' => 'currency', 'message' => $refusal]]], 403);
    }

    /**
     * The clearance row of this shop for the product named, or null -- including when the request's grant does not reach that
     * product (K-09).
     *
     * One bound for the three methods that ask: the status switch, the discount write and the delete. Null rather than a
     * refusal of its own, so each caller answers with the `clearance_product_not_found` it already answers, and a row of
     * another market is indistinguishable from a row that is not there.
     */
    private function ownedClearanceProduct(Request $request, array $relations = []): ?Model
    {
        if ($this->markets->anyProductOutsideTheGrant([$request['product_id']])) {
            return null;
        }

        return $this->stockClearanceProductRepo->getFirstWhere(
            params: ['product_id' => $request['product_id'], 'added_by' => 'vendor', 'user_id' => $request->seller->id],
            relations: $relations,
        );
    }
}
