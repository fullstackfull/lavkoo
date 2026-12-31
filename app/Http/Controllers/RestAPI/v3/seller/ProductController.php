<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Contracts\Repositories\AuthorRepositoryInterface;
use App\Contracts\Repositories\BrandRepositoryInterface;
use App\Contracts\Repositories\DigitalProductAuthorRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\PublishingHouseRepositoryInterface;
use App\Contracts\Repositories\RestockProductCustomerRepositoryInterface;
use App\Contracts\Repositories\RestockProductRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\WebConfigKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\v3\DigitalProductUploadRequest;
use App\Http\Requests\API\v3\ProductUploadImageRequest;
use App\Models\Author;
use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\Color;
use App\Models\DealOfTheDay;
use App\Models\DeliveryMan;
use App\Models\DigitalProductVariation;
use App\Models\FlashDealProduct;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductChange;
use App\Models\ProductSeo;
use App\Models\PublishingHouse;
use App\Models\Review;
use App\Models\Shop;
use App\Models\StockClearanceProduct;
use App\Models\Tag;
use App\Models\Translation;
use App\Rules\StoredFileNames;
use App\Repositories\DigitalProductPublishingHouseRepository;
use App\Services\Marketplace\ProductReview\ProductChangeReview;
use App\Services\Marketplace\ProductReview\TheChangeAsItsSellerReadsIt;
use App\Services\Marketplace\ProductReview\WhatIsLookedAt;
use App\Services\Catalog\ProductArchive;
use App\Services\Catalog\ReorderPoint;
use App\Services\Marketplace\ProductSuspension;
use App\Services\Catalogue\PriceFilter;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Marketplace\ShelfAsTheFormOpened;
use App\Services\Marketplace\ShelfCountedByHand;
use App\Services\Catalogue\ProductMoneyUnit;
use App\Services\Catalogue\ShelfQuantity;
use App\Services\DigitalProductFileService;
use App\Services\Marketplace\BrandRegistryService;
use App\Services\ProductBarcodeSheetService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\ProductService;
use App\Services\Seo\RulesForSearchEngines;
use App\Services\StockClearanceProductService;
use App\Traits\AnswersAProductToItsForm;
use App\Traits\CacheManagerTrait;
use App\Traits\FileManagerTrait;
use App\Traits\ProductTrait;
use App\Traits\SellerOwnedRecords;
use App\Utils\Convert;
use App\Services\Money\TheStoresExchangeRate;
use App\Utils\Helpers;
use App\Utils\ProductManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Modules\TaxModule\app\Traits\VatTaxManagement;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalog\TheVariantsASellerFormPosts;
use App\Services\Catalog\TheDiscountAProductFormPosts;
use App\Services\Catalog\TheLocaleListAProductFormPosts;
use App\Services\Catalog\ProductVariantSku;
use App\Services\Catalog\WhatACategoryAsksOfAProduct;
use App\Services\Catalog\UploadsAnInstallationWillTake;

class ProductController extends Controller
{
    use FileManagerTrait {
        delete as deleteFile;
        update as updateFile;
    }
    use AnswersAProductToItsForm, CacheManagerTrait, ProductTrait, SellerOwnedRecords;
    use VatTaxManagement;

    public function __construct(
        private readonly AuthorRepositoryInterface                 $authorRepo,
        private readonly PublishingHouseRepositoryInterface        $publishingHouseRepo,
        private readonly DigitalProductAuthorRepositoryInterface   $digitalProductAuthorRepo,
        private readonly DigitalProductPublishingHouseRepository   $digitalProductPublishingHouseRepo,
        private readonly StockClearanceProductService             $stockClearanceProductService,
        private readonly ProductRepositoryInterface                $productRepo,
        private readonly BrandRepositoryInterface                  $brandRepo,
        private readonly ProductService                            $productService,
        private readonly SellerMarketScope                         $sellerMarkets,
        private readonly RestockProductRepositoryInterface         $restockProductRepo,
        private readonly RestockProductCustomerRepositoryInterface $restockProductCustomerRepo,
        private readonly DigitalProductFileService                 $digitalFiles,
        private readonly TheVariantsASellerFormPosts               $sellerFormVariants,
        private readonly ProductMoneyUnit                          $moneyUnit,
        private readonly ProductChangeReview                       $changes,
        private readonly TheChangeAsItsSellerReadsIt               $changeAsRead,
    )
    {
    }

    public function getProductList(Request $request): JsonResponse
    {
        $seller = $request->seller;
        // The market the seller app is working in, inside the markets the token was granted (A1-06, K-09). The grant is the
        // bound and the market the app names is the choice inside it, which is how the order list has always read a market: a
        // seller working in Dubai is answered their Dubai catalogue, not their Dubai catalogue with Riyadh's mixed into it. A
        // token with no grant -- every seller while the switch is off -- reads the whole shop exactly as before.
        $products = $this->sellerMarkets->narrowToTheWorkingMarket(Product::with(['clearanceSale' => function ($query) {
                return $query->active();
            }])
            ->withCount('reviews')
            ->where(['added_by' => 'seller', 'user_id' => $seller['id']]))
            ->when(isset($request['filter_category_ids']) && !empty($request['filter_category_ids']) && is_array($request['filter_category_ids']) && count($request['filter_category_ids']) > 0,
                function ($query) use ($request) {
                    return \App\Utils\ProductManager::filterQueryForCategoryWithSubCategories(
                        request: $request,
                        query: $query,
                        productAddedBy: isset($request['added_by']) && $this->isAddedByInHouse(addedBy: $request['added_by']) ? 'admin' : 'seller',
                        productUserID: isset($request['added_by']) && !$this->isAddedByInHouse(addedBy: $request['added_by']) && isset($request['seller_id']) ? $request['seller_id'] : 0
                    );
                }
            )
            ->when(isset($request['status']), function ($query) use ($request) {
                return $query->where('status', $request['status']);
            })
            ->when(isset($request['request_status']), function ($query) use ($request) {
                return $query->where('request_status', $request['request_status']);
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'latest', function ($query) use ($request) {
                return $query->orderBy('id', 'desc');
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'oldest', function ($query) use ($request) {
                return $query->orderBy('id', 'asc');
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'best-selling', function ($query) use ($request) {
                return $query->withCount([
                    'orderDetails' => function ($query) {
                        return $query->where('delivery_status', 'delivered')->whereDoesntHave('refundStatus', function ($query) {
                            return $query->where(['status' => 'approved']);
                        });
                    },
                    'orderDetails as totalSoldAmount' => function ($query) {
                        return $query->select(DB::raw('SUM(qty * price)'))
                            ->where('delivery_status', 'delivered')
                            ->whereDoesntHave('refundStatus', function ($query) {
                                return $query->where(['status' => 'approved']);
                            });
                    }
                ])->orderBy('order_details_count', 'desc');
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'most-favorite', function ($query) use ($request) {
                return $query->with('reviews', function ($query) {
                    return $query->whereHas('product', function ($query) {
                        $query->active();
                    });
                })
                    ->withCount(['reviews' => function ($query) {
                        return $query->whereNull('delivery_man_id');
                    }])
                    ->withAvg('rating as ratings_average', 'rating')
                    ->orderByDesc('reviews_count');
            })
            ->orderBy('id', 'DESC')->get();
        $this->withTheirChanges($products);
        return response()->json($products, 200);
    }

    public function getVendorAllProducts($seller_id, Request $request): JsonResponse
    {
        return $this->theShopsOwnCatalogue(seller_id: $seller_id, request: $request, orderBeingEdited: null);
    }

    /**
     * The shop's own catalogue, as both of the seller API's two lists of it answer.
     *
     * `getVendorAllProducts` and `editOrderVendorAllProducts` were two copies of this, 231 of 240 normalised lines identical -- the largest
     * duplicate in the application by the measure of `docs/gcc/tools/which_figures_are_worked_out_twice.php`, which reported 2005 shared
     * runs of 25 tokens between them. The nine lines that differed are the only thing the order-edit list needs: the quantities already on
     * the order being edited are added back to each product's available stock, because a seller re-picking an order's lines may pick what
     * that order already holds. Everything else -- the ownership check that stops a seller reading a competitor's catalogue, the market
     * narrowing of A1-06 and K-09, the tax and clearance filters, the publisher and author indexes, the whole response shape -- had to be
     * written twice and would have had to be corrected twice, which is the hazard the duplicate net was built to find.
     *
     * @param int|string $seller_id the shop whose catalogue is asked for; it must be the caller's own
     * @param Order|null $orderBeingEdited the order whose lines a seller is re-picking, or nothing for the plain catalogue
     */
    private function theShopsOwnCatalogue($seller_id, Request $request, ?Order $orderBeingEdited): JsonResponse
    {
        // Ownership check: seller_api_auth proves WHO is calling, not WHICH shop they may read.
        // Without this an authenticated seller could still iterate {seller_id} and read a
        // competitor's full catalogue (IDOR).
        $authSellerId = $request['seller']->id ?? null;
        if ($authSellerId === null || (string) $authSellerId !== (string) $seller_id) {
            return response()->json(['message' => translate('Unauthorized')], 403);
        }

        $brandIds = json_decode($request['brand_ids'] ?? '', true);
        $categoryIds = json_decode($request['category_ids'] ?? '', true);
        $publishingHouseIds = json_decode($request['publishing_house_ids'] ?? '', true);
        $authorIds = json_decode($request['author_ids'] ?? '', true);

        $filterCategoryIds = json_decode($request['filter_category_ids'] ?? '', true);
        $filterSubCategoryIds = json_decode($request['filter_sub_category_ids'] ?? '', true);
        $filterSubSubCategoryIds = json_decode($request['filter_sub_sub_category_ids'] ?? '', true);
        $filterProductTypes = json_decode($request['product_types'] ?? '', true);
        $filterProductStatus = json_decode($request['product_status'] ?? '', true);

        $request->merge(['filter_category_ids' => $filterCategoryIds]);
        $request->merge(['filter_sub_category_ids' => $filterSubCategoryIds]);
        $request->merge(['filter_sub_sub_category_ids' => $filterSubSubCategoryIds]);

        $publishingHouseList = PublishingHouse::with(['publishingHouseProducts'])
            ->whereHas('publishingHouseProducts.product', function ($query) {
                return $query->active();
            })
            ->withCount(['publishingHouseProducts' => function ($query) {
                return $query->whereHas('product', function ($query) {
                    return $query->active();
                });
            }])->get();

        $productIdsForPublisher = [];

        foreach ($publishingHouseList as $publishingHouseGroup) {
            if (!empty($publishingHouseGroup?->publishingHouseProducts)) {
                foreach ($publishingHouseGroup->publishingHouseProducts as $publishingHouse) {
                    $productIdsForPublisher[] = $publishingHouse->product_id;
                }
            }
        }

        $productIdsForUnknownPublisher = Product::active()->where(['product_type' => 'digital'])->whereNotIn('id', $productIdsForPublisher)->pluck('id')->toArray();

        $authorList = Author::withCount(['digitalProductAuthor' => function ($query) {
            return $query->whereHas('product', function ($query) {
                return $query->active();
            });
        }])->get();

        $productIdsForAuthor = [];

        foreach ($authorList as $authorGroup) {
            if (!empty($authorGroup?->digitalProductAuthor)) {
                foreach ($authorGroup->digitalProductAuthor as $authorItem) {
                    $productIdsForAuthor[] = $authorItem->product_id;
                }
            }
        }

        $productIdsForUnknownAuthor = Product::active()->where(['product_type' => 'digital'])->whereNotIn('id', $productIdsForAuthor)->pluck('id')->toArray();

        // Held to the market the app is working in, inside the markets the token was granted, as the product list is (A1-06,
        // K-09). Two more lists of the shop's own catalogue, reached by naming the shop's own id.
        $products = $this->sellerMarkets->narrowToTheWorkingMarket(Product::when($request['offer_type'] == 'clearance_sale', function ($query) {
                return $query->active();
            }))->with(['brand', 'category', 'rating', 'tags', 'reviews', 'seoInfo', 'digitalVariation', 'digitalProductAuthors' => function ($query) {
                return $query->with(['author']);
            }, 'digitalProductPublishingHouse' => function ($query) {
                return $query->with(['publishingHouse']);
            }, 'clearanceSale' => function ($query) {
                return $query->active();
            }, 'taxVats' => function ($query) {
                return $query->with(['tax'])->wherehas('tax', function ($query) {
                    return $query->where('is_active', 1);
                });
            }])
            ->withCount('reviews')
            ->where(['user_id' => $seller_id, 'added_by' => 'seller'])
            ->when($request['search'], function ($query) use ($request) {
                $key = searchTerms($request['search']);
                foreach ($key as $value) {
                    $query->namedLike($value);
                }
            })->when($request['search'] && $request['offer_type'] == 'clearance_sale', function ($query) {
                $clearanceSaleProductIds = StockClearanceProduct::pluck('product_id')->toArray();
                return $query->whereNotIn('id', $clearanceSaleProductIds);
            })
            ->when(in_array($request['product_type'], ['physical', 'digital']), function ($query) use ($request) {
                return $query->where(['product_type' => $request['product_type']]);
            })
            ->when(isset($request['product_types']) && is_array($filterProductTypes), function ($query) use ($request, $filterProductTypes) {
                return $query->whereIn('product_type', $filterProductTypes);
            })
            ->when($request->has('brand_ids') && json_decode($request['brand_ids'] ?? '', true), function ($query) use ($request) {
                $query->whereIn('brand_id', json_decode($request['brand_ids'] ?? '', true));
            })
            ->when($request->has('category_ids') && $categoryIds, function ($query) use ($categoryIds) {
                $query->where(function ($query) use ($categoryIds) {
                    return $query->whereIn('category_id', $categoryIds)
                        ->orWhereIn('sub_category_id', $categoryIds)
                        ->orWhereIn('sub_sub_category_id', $categoryIds);
                });
            })
            ->when($request->has('filter_category_ids') && !empty($filterCategoryIds) && is_array($filterCategoryIds) && count($filterCategoryIds) > 0,
                function ($query) use ($request) {
                    return \App\Utils\ProductManager::filterQueryForCategoryWithSubCategories(
                        request: $request,
                        query: $query,
                        productAddedBy: isset($request['added_by']) && $this->isAddedByInHouse(addedBy: $request['added_by']) ? 'admin' : 'seller',
                        productUserID: isset($request['added_by']) && !$this->isAddedByInHouse(addedBy: $request['added_by']) && isset($request['seller_id']) ? $request['seller_id'] : 0
                    );
                }
            )
            ->when(isset($request['status']), function ($query) use ($request) {
                return $query->where('status', $request['status']);
            })
            ->when(isset($request['product_status']) && is_array($filterProductStatus), function ($query) use ($request, $filterProductStatus) {
                return $query->whereIn('status', $filterProductStatus);
            })
            ->when(isset($request['request_status']), function ($query) use ($request) {
                return $query->where('request_status', $request['request_status']);
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'latest', function ($query) use ($request) {
                return $query->orderBy('id', 'desc');
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'oldest', function ($query) use ($request) {
                return $query->orderBy('id', 'asc');
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'best-selling', function ($query) use ($request) {
                return $query->withCount([
                    'orderDetails' => function ($query) {
                        return $query->where('delivery_status', 'delivered')->whereDoesntHave('refundStatus', function ($query) {
                            return $query->where(['status' => 'approved']);
                        });
                    },
                    'orderDetails as totalSoldAmount' => function ($query) {
                        return $query->select(DB::raw('SUM(qty * price)'))
                            ->where('delivery_status', 'delivered')
                            ->whereDoesntHave('refundStatus', function ($query) {
                                return $query->where(['status' => 'approved']);
                            });
                    }
                ])->orderBy('order_details_count', 'desc');
            })
            ->when(isset($request['filter_sort_by']) && $request['filter_sort_by'] == 'most-favorite', function ($query) use ($request) {
                return $query->with('reviews', function ($query) {
                    return $query->whereHas('product', function ($query) {
                        $query->active();
                    });
                })
                    ->withCount(['reviews' => function ($query) {
                        return $query->whereNull('delivery_man_id');
                    }])
                    ->withAvg('rating as ratings_average', 'rating')
                    ->orderByDesc('reviews_count');
            })
            ->when((PriceFilter::askedFor($request['min_price'] ?? null) ?? 0) > 0, function ($query) use ($request) {
                $minPrice = Convert::usdPaymentModule(PriceFilter::askedFor($request['min_price'] ?? null), \request('currency_code'));
                return $query->where('unit_price', '>=', $minPrice);
            })
            ->when(PriceFilter::askedFor($request['max_price'] ?? null) !== null, function ($query) use ($request) {
                $maxPrice = Convert::usdPaymentModule(PriceFilter::askedFor($request['max_price'] ?? null), \request('currency_code'));
                return $query->where('unit_price', '<=', $maxPrice);
            })
            ->when(isset($request['start_date']) && checkDateFormatInMDYAndTime(dateTime: $request['start_date']), function ($query) use ($request) {
                return $query->whereDate('created_at', '>=', Carbon::createFromFormat('m/d/Y h:i:s A', $request['start_date']));
            })
            ->when(isset($request['end_date']) && checkDateFormatInMDYAndTime(dateTime: $request['end_date']), function ($query) use ($request) {
                return $query->whereDate('created_at', '<=', Carbon::createFromFormat('m/d/Y h:i:s A', $request['end_date']));
            })
            ->when($request->has('publishing_house_ids') && !empty($publishingHouseIds), function ($query) use ($request, $productIdsForUnknownPublisher, $publishingHouseIds) {
                $publishingHouseList = PublishingHouse::whereIn('id', $publishingHouseIds)->with(['publishingHouseProducts'])->withCount(['publishingHouseProducts' => function ($query) {
                    return $query->whereHas('product', function ($query) {
                        return $query->active();
                    });
                }])->get();

                $publishingHouseProductIds = [];

                foreach ($publishingHouseList as $publishingHouseGroup) {
                    if (!empty($publishingHouseGroup?->publishingHouseProducts)) {
                        foreach ($publishingHouseGroup->publishingHouseProducts as $publishingHouse) {
                            $publishingHouseProductIds[] = $publishingHouse->product_id;
                        }
                    }
                }

                if (in_array(0, $publishingHouseIds)) {
                    $publishingHouseProductIds = array_merge($publishingHouseProductIds, $productIdsForUnknownPublisher);
                }

                return $query->where(['product_type' => 'digital'])->whereIn('id', $publishingHouseProductIds);
            })
            ->when($request->has('author_ids') && !empty($authorIds) && is_array($authorIds), function ($query) use ($request, $productIdsForUnknownAuthor, $authorIds) {
                $authorList = Author::whereIn('id', $authorIds)->withCount(['digitalProductAuthor' => function ($query) {
                    return $query->whereHas('product', function ($query) {
                        return $query->active();
                    });
                }])->get();


                $authorProductIds = [];
                foreach ($authorList as $authorGroup) {
                    if (!empty($authorGroup?->digitalProductAuthor)) {
                        foreach ($authorGroup->digitalProductAuthor as $authorItem) {
                            $authorProductIds[] = $authorItem->product_id;
                        }
                    }
                }
                if (in_array(0, $authorIds)) {
                    $authorProductIds = array_merge($authorProductIds, $productIdsForUnknownAuthor);
                }
                return $query->where(['product_type' => 'digital'])->whereIn('id', $authorProductIds);
            })
            ->latest()
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $products->map(function ($product) use ($orderBeingEdited) {
            $product->digital_product_authors_names = $this->productService->getProductAuthorsInfo(product: $product)['names'];
            $product->digital_product_publishing_house_names = $this->productService->getProductPublishingHouseInfo(product: $product)['names'];
            $this->withItsCurrency(product: $product);

            if ($orderBeingEdited) {
                $currentStock = max(0, $product->current_stock);
                $checkDetailsQty = collect($orderBeingEdited?->details)?->where('product_id', $product['id'])?->sum('qty') ?? 0;
                if ($checkDetailsQty > 0) {
                    $currentStock += $checkDetailsQty;
                }
                $product->current_stock = $currentStock;
            }

            return $product;
        });

        $this->withTheirChanges($products->getCollection());
        $productsFinal = Helpers::product_data_formatting($products->items(), true);

        return response()->json([
            'total_size' => $products->total(),
            'limit' => (int)$request['limit'],
            'offset' => (int)$request['offset'],
            'products' => $productsFinal,
            'brand_ids' => $request->has('brand_ids') ? $brandIds : null,
            'category_ids' => $request->has('category_ids') ? $categoryIds : null,
            'product_type' => $request['product_type'] ?? null,
            'search' => $request['search'] ?? null,
            'max_price' => $request['max_price'] ?? null,
            'min_price' => $request['min_price'] ?? null,
            'start_date' => $request['start_date'] ?? null,
            'end_date' => $request['end_date'] ?? null,
            'offer_type' => $request['offer_type'] ?? null,
            'publishing_house_ids' => $request->has('publishing_house_ids') ? $publishingHouseIds : null,
            'author_ids' => $request->has('author_ids') ? $authorIds : null,
            'filter_category_ids' => $request->has('filter_category_ids') ? $filterCategoryIds : null,
            'filter_sub_category_ids' => $request->has('filter_sub_category_ids') ? $filterSubCategoryIds : null,
            'filter_sub_sub_category_ids' => $request->has('filter_sub_sub_category_ids') ? $filterSubSubCategoryIds : null,
            'status' => $request['status'] ?? null,
            'request_status' => $request['request_status'] ?? null,
            'filter_sort_by' => $request['filter_sort_by'] ?? null,
        ], 200);
    }

    public function editOrderVendorAllProducts($seller_id, Request $request): JsonResponse
    {
        return $this->theShopsOwnCatalogue(
            seller_id: $seller_id,
            request: $request,
            orderBeingEdited: Order::where('id', $request['order_id'])->first(),
        );
    }

    public function details(Request $request, $id): JsonResponse
    {
        $product = $this->productOfThisShop($request, Product::withoutGlobalScopes()->with(['seoInfo', 'digitalProductAuthors', 'digitalProductPublishingHouse', 'clearanceSale' => function ($query) {
            return $query->active();
        }, 'taxVats' => function ($query) {
            return $query->with(['tax'])->wherehas('tax', function ($query) {
                return $query->where('is_active', 1);
            });
        }, 'translations'])
        ->withCount('reviews'), $id);

        if (isset($product)) {
            $this->withTheirChanges(collect([$product]));
            $product = Helpers::product_data_formatting($this->withItsCurrency(product: $product), false);
        }
        return response()->json($product, 200);
    }

    public function getProductImages(Request $request, $id):JsonResponse
    {
        $product = $this->productOfThisShop($request, Product::query(), $id);
        $productImage = [];
        if (isset($product)) {
            $product = $this->asItsFormWantsIt($request, $product);
            $productImage = [
                'images' => json_decode($product->images),
                'color_image' => json_decode($product->color_image),
                'images_full_url' => $product->images_full_url,
                'color_images_full_url' => $product->color_images_full_url,
            ];
        }
        return response()->json($productImage, 200);
    }

    public function stock_out_list(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $stockLimit = $seller['stock_limit'] <= 0 ? getWebConfig(name: 'stock_limit') : $seller['stock_limit'];

        $ofThisShop = Product::withCount('reviews')
            ->with(['seoInfo', 'digitalProductAuthors', 'digitalProductPublishingHouse', 'clearanceSale' => function ($query) {
                return $query->active();
            }])
            ->where(['added_by' => 'seller', 'user_id' => $seller->id, 'product_type' => 'physical', 'request_status' => 1]);

        // Narrowed to the market this request works in, as `products/list` is: a shelf count is a figure of the catalogue, and the
        // shop's catalogue is not one list on this screen and another on that one (K-09).
        $products = $this->sellerMarkets->narrowToTheWorkingMarket($ofThisShop)
            ->when($stockLimit <= 0, function ($query) {
                return $query->where('current_stock', 0);
            })
            ->when($stockLimit > 0, function ($query) use ($stockLimit) {
                return ReorderPoint::lowOnly(products: $query, belowTheShops: (int) $stockLimit);
            })
            ->paginate(PagedList::sizeOrTheShopsDefault($request['limit']), ['*'], 'page', PagedList::pageCountedFromOne($request['offset']));

        $products->map(function ($data) {
            return Helpers::product_data_formatting($this->withItsCurrency(product: $data));
        });

        return response()->json([
            'total_size' => $products->total(),
            'limit' => (int)$request['limit'],
            'offset' => (int)$request['offset'],
            'products' => $products->items()
        ], 200);
    }

    public function upload_images(ProductUploadImageRequest $request):JsonResponse
    {
        $path = $request['type'] == 'product' ? '' : $request['type'] . '/';
        $image = $this->upload('product/' . $path, 'webp', $request->file('image'));
        if ($request['colors_active'] == "true") {
            $color_image = array(
                "color" => !empty($request['color']) ? str_replace('#', '', $request['color']) : null,
                "image_name" => $image,
            );
        } else {
            $color_image = null;
        }

        return response()->json([
            'image_name' => $image,
            'type' => $request['type'],
            'color_image' => $color_image,
            'storage' => config('filesystems.disks.default') ?? 'public',
        ], 200);
    }

    // Digital product file upload
    public function upload_digital_product(DigitalProductUploadRequest $request):JsonResponse
    {
        $seller = $request->seller;
        try {
            $file = $this->digitalFiles->store(file: $request->file('digital_file_ready'));

            return response()->json(['digital_file_ready_name' => $file], 200);
        } catch (\Exception $e) {
            return response()->json(['errors' => $e], 403);
        }
    }


    public function downloadDigitalFile(Request $request, $id): BinaryFileResponse|JsonResponse
    {
        return $this->digitalFiles->download(name: $this->digitalFiles->nameOfProductOfSeller(sellerId: $request->seller['id'], id: $id)) ?? $this->fileNotFound();
    }

    public function downloadDigitalVariationFile(Request $request, $id): BinaryFileResponse|JsonResponse
    {
        return $this->digitalFiles->download(name: $this->digitalFiles->nameOfVariationOfSeller(sellerId: $request->seller['id'], id: $id)) ?? $this->fileNotFound();
    }

    private function fileNotFound(): JsonResponse
    {
        return response()->json(['errors' => [['code' => 'file', 'message' => translate('file_not_found')]]], 404);
    }

    public function deleteDigitalProduct(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required',
            'variant_key' => 'required',
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        if (!$this->ownsProduct(request: $request, productId: $request['product_id'])) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }

        $variation = DigitalProductVariation::where(['product_id' => $request['product_id'], 'variant_key' => $request['variant_key']])->first();
        if ($variation) {
            DigitalProductVariation::where(['id' => $variation['id']])->update(['file' => null]);
            return response()->json([
                'status' => 1,
                'message' => translate('delete_successful')
            ]);
        }
        return response()->json([
            'status' => 0,
            'message' => translate('delete_unsuccessful')
        ]);
    }

    public function add_new(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $codeScope = app(ProductCodeScope::class);

        $digitalVariants = $this->digitalVariantsPosted(request: $request);
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            'category_id' => 'required',
            'product_type' => 'required',
            // Which kind of digital product this is, and -- for a ready one -- the file itself. The panel's two forms
            // (ProductAddRequest:55, ProductUpdateRequest:64) and both v2 halves (:161, :403) have always asked the first, and
            // v2's add asks the second as well (:162). This half asked NEITHER, so a post of `product_type=digital` carrying no
            // `digital_product_type` wrote null into the column (:696), and a `ready_product` with no file left the column null
            // because the upload below is guarded by `&& $request['digital_file_ready']`.
            //
            // A null type is not a value any reader of the column knows. The branches that decide what a digital line delivers
            // -- OrderManager:2922 (the re-order), OrderManager:1452 (the committed sale), TillSaleWriter:254 -- each key on
            // `ready_product` or `ready_after_sell`, so a null matched none of them: the line stayed valid and was priced at
            // unit_price with nothing to deliver. The branch written to refuse exactly a fileless ready product
            // ('This digital ready product is missing its associated file') also asks for `ready_product`, so a null type never
            // reached it either.
            'digital_product_type' => 'required_if:product_type,==,digital',
            'unit' => 'required_if:product_type,==,physical',
            'images' => ['required', new StoredFileNames()],
            'thumbnail' => ['required', new StoredFileNames()],
            'color_image' => [new StoredFileNames()],
            'digital_file_ready' => [Rule::requiredIf($request['digital_product_type'] == 'ready_product' && $digitalVariants === []), new StoredFileNames()],
            'meta_image' => [new StoredFileNames()],
            'discount_type' => 'required|in:percent,flat',
            'lang' => 'required',
            // `numeric` is what makes the bound measure the price's VALUE: without it Laravel measures the string's LENGTH, so
            // this `min:1` refused a one-character post and nothing else, and `abc`, `-7` and `0` were taken as a selling price.
            // The rule is the one the panel's two forms have always asked.
            'unit_price' => 'required|numeric|gt:0',
            'discount' => 'required|gt:-1',
            'shipping_cost' => 'required_if:product_type,==,physical|gt:-1',
            'code' => ['required', 'min:6', 'max:20', 'regex:/^[a-zA-Z0-9]+$/', $codeScope->uniqueRuleForCode(country: $codeScope->countryOfNewProduct(addedBy: 'seller'))],
            'barcode' => $codeScope->rulesForBarcode(country: $codeScope->countryOfNewProduct(addedBy: 'seller'), sellerId: (int) $seller['id']),
            'minimum_order_qty' => 'required|numeric|min:1',
            ReorderPoint::COLUMN => ReorderPoint::RULE,
        ] + PostedProductFigures::rules(fields: array_keys($request->all())), [
            'name.required' => translate('Product name is required!'),
            'unit.required_if' => translate('Unit is required!'),
            'category_id.required' => translate('category is required!'),
            'digital_product_type.required_if' => translate('digital_product_type_is_required!'),
            'digital_file_ready.required' => translate('Ready_product_upload_is_required!'),
            'shipping_cost.required_if' => translate('shipping_cost_is_required'),
            'images.required' => translate('product_images_is_required'),
            // `thumbnail` is this validator's field; `image` is the panel add form's, whose message array both seller API versions
            // copied. Under that name the key matched no rule and the sentence was never shown.
            'thumbnail.required' => translate('Product thumbnail is required!'),
            'code.required' => translate('Code is required!'),
            'code.min' => translate('code_with_a_minimum_length_requirement_of_6_characters'),
            'code.max' => translate('please_ensure_your_code_does_not_exceed_20_characters'),
            'minimum_order_qty.required' => translate('The minimum order quantity is required!'),
            'minimum_order_qty.min' => translate('The minimum order quantity must be positive!'),
        ]);

        app(ProductVariantSku::class)->guard(validator: $validator, request: $request, country: $codeScope->countryOfNewProduct(addedBy: 'seller'));
        app(WhatACategoryAsksOfAProduct::class)->guard(validator: $validator, request: $request);

        $validator->after($this->brandClaimGuard($request, $seller));
        $validator->after($this->marketGuard());
        $validator->after(function ($validator) use ($request, $digitalVariants) {
            $withoutFile = array_filter($digitalVariants, fn (string $variant): bool => !$request->hasFile('digital_files_' . $variant));
            if ($request['digital_product_type'] == 'ready_product' && $withoutFile !== []) {
                $validator->errors()->add('digital_files', translate('Digital_files_are_required') . '!');
            }
        });

        $this->refuseWhatBothOfThisApisProductFormsRefuse(request: $request, validator: $validator);

        // Every write below indexes the posted text lists by the position of the asked locale in `lang`, so a `lang` that is not
        // a list of language codes is a 500 or a half-written product rather than a refusal -- the shapes, and what each one does
        // today, are measured in {@see \App\Services\Catalog\TheLocaleListAProductFormPosts}. Answered here, where the list is
        // first needed, and not at this method's own refusal return, which stands below the indexing.
        if (app(TheLocaleListAProductFormPosts::class)->listPostedIn($request['lang']) === null) {
            $validator->errors()->add('lang', app(TheLocaleListAProductFormPosts::class)->theRefusalForAListThatIsNotOne());

            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $category = [];
        if ($request['category_id'] != null) {
            $category[] = ['id' => $request['category_id'], 'position' => 1];
        }
        if ($request['sub_category_id'] != null) {
            $category[] = ['id' => $request['sub_category_id'], 'position' => 2];
        }
        if ($request['sub_sub_category_id'] != null) {
            $category[] = ['id' => $request['sub_sub_category_id'], 'position' => 3];
        }

        $requestLanguage = json_decode($request['lang'], true);
        $requestName = json_decode($request['name'], true);
        $requestDescription = json_decode($request['description'], true);
        $requestColors = json_decode($request['colors'], true);
        $requestImages = json_decode($request['images'], true);
        $requestColorImages = json_decode($request['color_image'], true);
        $requestTags = json_decode($request['tags'], true);
        $requestChoiceArray = json_decode($request['choice'], true);
        $requestChoiceNo = json_decode($request['choice_no'], true);
        $requestChoiceAttributes = json_decode($request['choice_attributes'], true);
        $storage = config('filesystems.disks.default') ?? 'public';
        // The market the seller works in, not the table default (K-04). Empty for a seller with no market grant, so the insert is
        // the one it always was. The market was checked against the grant before the controller ran, so this cannot name another.
        $productArray = $this->sellerMarkets->newProductAttributes() + ReorderPoint::attributes(form: $request) + [
            'user_id' => $seller->id,
            'shop_id' => Shop::where('seller_id', $seller->id)->first()->id ?? null,
            'added_by' => "seller",
            'name' => $requestName[array_search(Helpers::default_lang(), $requestLanguage)],
            'slug' => Str::slug($requestName[array_search(Helpers::default_lang(), $requestLanguage)], '-') . '-' . Str::random(6),
            'category_ids' => json_encode($category),
            'category_id' => $request['category_id'],
            'sub_category_id' => $request['sub_category_id'],
            'sub_sub_category_id' => $request['sub_sub_category_id'],
            'brand_id' => $request['product_type'] == "physical" ? ( $request['brand_id'] ?? null) : null,
            'unit' => $request['product_type'] == 'physical' ? $request['unit'] : null,
            'product_type' => $request['product_type'],
            'digital_product_type' => $request['product_type'] == 'digital' ? $request['digital_product_type'] : null,
            'code' => $request['code'],
            'barcode' => $request['barcode'] ?: null,
            'minimum_order_qty' => $request['minimum_order_qty'],
            'details' => $requestDescription[array_search(Helpers::default_lang(), $requestLanguage)],
            'images' => json_encode($requestImages),
            'color_image' => json_encode($requestColorImages),
            'thumbnail' => $request['thumbnail'],
            'thumbnail_storage_type' => $request['thumbnail'] ? $storage : null,
        ];

        if ($request['product_type'] == 'digital' && $request['digital_product_type'] == 'ready_product' && $request['digital_file_ready']) {
            $this->refuseAReadyDigitalFileTheInstallationWillNotTake(request: $request, validator: $validator);
            $productArray['digital_file_ready'] = $request['digital_file_ready'];
            $productArray['digital_file_ready_storage_type'] = $storage;
        }

        if ($request->has('colors_active') && $request->has('colors') && count($requestColors) > 0) {
            $productArray['colors'] = $request['product_type'] == 'physical' ? json_encode($requestColors) : json_encode([]);
        } else {
            $colors = [];
            $productArray['colors'] = $request['product_type'] == 'physical' ? json_encode($colors) : json_encode([]);
        }

        $choiceOptions = $this->sellerFormVariants->attributesPostedFor(
            request: $request,
            attributeNumbers: $requestChoiceNo,
            titles: $requestChoiceArray,
        );
        $productArray['choice_options'] = $request['product_type'] == 'physical' ? json_encode($choiceOptions) : json_encode([]);

        // Moved up from below the variation loop. The loop sums the posted per-variant quantities, and it did that BEFORE this
        // refusal was returned, so `qty_Red = 'banana'` was `Unsupported operand types: int + string` -- a 500 -- however the
        // rules read. Nothing between here and where this stood registers anything further on the validator, so the refusal
        // is the same refusal; it is only produced before the figures are added up instead of after.
        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $variants = $this->sellerFormVariants->variantsPostedFor(
            request: $request,
            colors: $requestColors,
            attributeNumbers: $requestChoiceNo,
        );
        $variations = $variants['variations'];
        $stock_count = $variants['stock_count'];

        $digitalFileOptions = self::getDigitalVariationOptions(request: $request);
        $digitalFileCombinations = self::getDigitalVariationCombinations(arrays: $digitalFileOptions);

        $previewFile = '';
        if ($request['product_type'] == 'digital' && $request->has('preview_file')) {
            $previewFile = $this->fileUpload(dir: 'product/preview/', format: $request['preview_file']->getClientOriginalExtension(), file: $request['preview_file']);
        }

        $productArray += [
            'variation' => $request['product_type'] == 'physical' ? json_encode($variations) : json_encode([]),
            'unit_price' => $this->amountAsStored(typed: $request['unit_price']),
            'purchase_price' => 0,
            'discount' => $request['discount_type'] == 'flat' ? $this->amountAsStored(typed: $request['discount']) : $request['discount'],
            'discount_type' => $request['discount_type'],

            'attributes' => $request['product_type'] == 'physical' ? json_encode($requestChoiceAttributes) : json_encode([]),
            // `abs()` stood here. It was reached with the posted string itself, so a variant quantity of 'banana' or '' was
            // `abs(): Argument #1 ($num) must be of type int|float, string given` -- a 500 on the form -- and a posted -5
            // became a shelf of +5. `PostedProductFigures::rules()` now refuses both before this line, which
            // leaves `abs()` with nothing to do on a sum of figures that cannot be negative.
            'current_stock' => $request['product_type'] == 'physical' ? $stock_count : 999999999,

            'video_provider' => 'youtube',
            'video_url' => $request['video_url'],
            'request_status' => app(WhatIsLookedAt::class)->firstState([$request['category_id'], $request['sub_category_id'], $request['sub_sub_category_id']], (int) $seller['id']),
            'status' => 0,
            'shipping_cost' => $request['product_type'] == 'physical' ? $this->amountAsStored(typed: $request['shipping_cost']) : 0,
            'multiply_qty' => ($request['product_type'] == 'physical') ? ($request['multiplyQTY'] == 1 ? 1 : 0) : 0,
            'digital_product_file_types' => $request->has('extensions_type') ? json_decode($request['extensions_type'], true) : [],
            'digital_product_extensions' => $digitalFileCombinations,
            'preview_file' => $previewFile,
            'preview_file_storage_type' => $request->has('preview_file') ? $storage : null,
        ];

        $product = Product::create($productArray);

        $this->updateProductAuthorAndPublishingHouse(request: $request, product: $product);
        $digitalFileArray = self::getAddProductDigitalVariationData(request: $request, product: $product);
        foreach ($digitalFileArray as $digitalFile) {
            DigitalProductVariation::create($digitalFile);
        }

        ProductSeo::create(self::getProductSEOData(request: $request, product: $product));

        $productTagIds = [];
        if ($request['tags'] && count($requestTags) > 0) {
            foreach ($requestTags as $key => $value) {
                $tag = Tag::firstOrNew(['tag' => trim($value)]);
                $tag->save();
                $productTagIds[] = $tag->id;
            }
        }
        $product->tags()->sync($productTagIds);

        $data = [];
        foreach ($requestLanguage as $index => $key) {
            if ($requestName[$index] && $key != Helpers::default_lang()) {
                $data[] = [
                    'translationable_type' => 'App\Models\Product',
                    'translationable_id' => $product->id,
                    'locale' => $key,
                    'key' => 'name',
                    'value' => $requestName[$index],
                ];
            }
            if ($requestDescription[$index] && $key != Helpers::default_lang()) {
                $data[] = [
                    'translationable_type' => 'App\Models\Product',
                    'translationable_id' => $product->id,
                    'locale' => $key,
                    'key' => 'description',
                    'value' => $requestDescription[$index],
                ];
            }
        }
        Translation::insert($data);

        $this->getAddTaxData(
            taxableType: \App\Models\Product::class,
            taxableId: $product->id,
            taxIds: json_decode($request['tax_ids'] ?? '[]', true) ?? []
        );

        return response()->json(['message' => translate('successfully product added!'), 'request' => $request->all()], 200);
    }

    public function updateProductAuthorAndPublishingHouse(object|array $request, object|array $product): void
    {
        if ($request['product_type'] == 'digital') {
            if ($request->has('authors')) {
                $authorIds = [];
                foreach (json_decode($request['authors'], true) as $author) {
                    $authorId = $this->authorRepo->updateOrCreate(params: ['name' => $author], value: ['name' => $author]);
                    $authorIds[] = $authorId?->id;
                }

                foreach ($authorIds as $author) {
                    $productAuthorData = ['author_id' => $author, 'product_id' => $product->id];
                    $this->digitalProductAuthorRepo->updateOrCreate(params: $productAuthorData, value: $productAuthorData);
                }

                $this->digitalProductAuthorRepo->deleteWhereNotIn(filters: ['product_id' => $product->id], whereNotIn: ['author_id' => $authorIds]);
            } else {
                $this->digitalProductAuthorRepo->delete(params: ['product_id' => $product->id]);
            }

            if ($request->has('publishing_house')) {
                $publishingHouseIds = [];
                foreach (json_decode($request['publishing_house'], true) as $publishingHouse) {
                    $publishingHouseId = $this->publishingHouseRepo->updateOrCreate(params: ['name' => $publishingHouse], value: ['name' => $publishingHouse]);
                    $publishingHouseIds[] = $publishingHouseId?->id;
                }

                foreach ($publishingHouseIds as $publishingHouse) {
                    $publishingHouseData = ['publishing_house_id' => $publishingHouse, 'product_id' => $product->id];
                    $this->digitalProductPublishingHouseRepo->updateOrCreate(params: $publishingHouseData, value: $publishingHouseData);
                }
                $this->digitalProductPublishingHouseRepo->deleteWhereNotIn(filters: ['product_id' => $product->id], whereNotIn: ['publishing_house_id' => $publishingHouseIds]);
            } else {
                $this->digitalProductPublishingHouseRepo->delete(params: ['product_id' => $product->id]);
            }
        } else {
            $this->digitalProductAuthorRepo->delete(params: ['product_id' => $product->id]);
            $this->digitalProductPublishingHouseRepo->delete(params: ['product_id' => $product->id]);
        }
    }

    public function getAddProductDigitalVariationData(object $request, object|array $product)
    {
        $digitalFileOptions = self::getDigitalVariationOptions(request: $request);
        $digitalFileCombinations = self::getDigitalVariationCombinations(arrays: $digitalFileOptions);

        $digitalFiles = [];
        foreach ($digitalFileCombinations as $combinationKey => $combination) {
            foreach ($combination as $item) {
                $string = $combinationKey . '-' . str_replace(' ', '', $item);
                $uniqueKey = strtolower(str_replace('-', '_', $string));
                $fileItem = $request->file('digital_files_' . $uniqueKey);
                $uploadedFile = '';
                if ($fileItem) {
                    $uploadedFile = $this->digitalFiles->store(file: $fileItem);
                }
                $digitalFiles[] = [
                    'product_id' => $product->id,
                    'variant_key' => json_decode($request['digital_product_variant_key'], true)[$uniqueKey],
                    'sku' => json_decode($request['digital_product_sku'], true)[$uniqueKey],
                    'price' => $this->digitalVariantPrice(request: $request, uniqueKey: $uniqueKey),
                    'file' => $uploadedFile,
                ];
            }
        }
        return $digitalFiles;
    }

    /** @return list<string> the names a digital product's variations carry in the form, of which each has a file of its own */
    private function digitalVariantsPosted(object $request): array
    {
        $variants = [];
        foreach (self::getDigitalVariationCombinations(arrays: self::getDigitalVariationOptions(request: $request)) as $combinationKey => $combination) {
            foreach ($combination as $item) {
                $variants[] = strtolower(str_replace('-', '_', $combinationKey . '-' . str_replace(' ', '', $item)));
            }
        }

        return $variants;
    }

    public function getDigitalVariationOptions(object $request): array
    {
        $options = [];
        if ($request->has('extensions_type')) {
            foreach ((json_decode($request['extensions_type'], true) ?? []) as $type) {
                $type = str_replace(' ', '_', $type);
                $name = 'extensions_options_' . $type;
                $decoded = json_decode($request[$name] ?? '[]', true);
                $options[$type] = is_array($decoded) ? $decoded : [];
            }
        }
        return $options;
    }

    public function getDigitalVariationCombinations(array $arrays = []): array
    {
        $result = [];
        if (count($arrays) > 0) {
            foreach ($arrays as $arrayKey => $array) {
                foreach ($array as $key => $value) {
                    if ($value) {
                        $result[$arrayKey][] = $value;
                    }
                }
            }
        }
        return $result;
    }

    public function edit(Request $request, $id): JsonResponse
    {
        $product = Product::withoutGlobalScopes()->with('translations', 'tags', 'digitalVariation', 'seoInfo')->withCount('reviews')->ofSeller(sellerId: $request->seller->id)->find($id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        // Both gates stand: the lookup above refuses a product that is not this seller's, and this one holds it to the
        // markets the token was granted. The formatting happens once, on the way out.
        $product = $this->productOfThisShop($request, Product::withoutGlobalScopes()->with('translations', 'tags', 'digitalVariation', 'seoInfo')->withCount('reviews'), $id);

        if ($product === null) {
            return $this->productNotFound();
        }

        $product = $this->asItsFormWantsIt($request, $product);
        $stored = $this->theNameAndTheDetailsAsStored(product: $product);
        $this->withTheirChanges(collect([$product]));
        ShelfAsTheFormOpened::remember(product: $product, sellerId: $request->seller->id);

        return response()->json(array_merge(Helpers::product_data_formatting($this->withItsCurrency(product: $product))->toArray(), $stored), 200);
    }

    public function updateProduct(Request $request, $id): JsonResponse
    {
        $storage = config('filesystems.disks.default') ?? 'public';
        $seller = $request->seller;
        // One lookup, not two. This had read the product twice: `Product::ofSeller(sellerId:)` -- which is
        // `where(['added_by' => 'seller', 'user_id' => $sellerId])`, see `Product::scopeOfSeller()` -- and then
        // `productOfThisShop()`, whose own `where` is that same pair plus the market grant. Both refusals answer the
        // identical 404 body, `{errors:[{code:'product',message:translate('product_not_found')}]}`, so the first read
        // refused nothing the second does not and cost a query and a second eager load of the relations per update.
        $product = $this->productOfThisShop($request, Product::with(['digitalVariation', 'seoInfo'])->withCount('reviews'), $id);

        if ($product === null) {
            return $this->productNotFound();
        }
        $oldProductData = $product;
        $codeScope = app(ProductCodeScope::class);
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            'category_id' => 'required',
            'product_type' => 'required',
            // The same question the add half now asks, and the one all four of this resource's twins have always asked -- see
            // that half for what a null `digital_product_type` costs the line it is sold on.
            //
            // The ready FILE is deliberately not asked for here, where the add asks for it: an edit of a ready product that
            // already has its file posts no file, and the write below keeps the stored one (there is no branch that nulls
            // `digital_file_ready` for a `ready_product` with nothing posted). v2's update asks only this rule too; the panel's
            // update asks the file question by hand against the stored row (ProductUpdateRequest:271), which is a different
            // shape from a validator rule and is not what this change is for.
            'digital_product_type' => 'required_if:product_type,==,digital',
            'unit' => 'required_if:product_type,==,physical',
            'discount_type' => 'required|in:percent,flat',
            'lang' => 'required',
            // `numeric` is what makes the bound measure the price's VALUE: without it Laravel measures the string's LENGTH, so
            // this `min:1` refused a one-character post and nothing else, and `abc`, `-7` and `0` were taken as a selling price.
            // The rule is the one the panel's two forms have always asked.
            'unit_price' => 'required|numeric|gt:0',
            'discount' => 'required|gt:-1',
            'shipping_cost' => 'required_if:product_type,==,physical|gt:-1',
            'minimum_order_qty' => 'required|numeric|min:1',
            ReorderPoint::COLUMN => ReorderPoint::RULE,
            'code' => ['required', 'min:6', 'max:20', 'regex:/^[a-zA-Z0-9]+$/', $codeScope->uniqueRuleForCode(country: $codeScope->countryOfProduct($product), ignoreProductId: $product->id)],
            'barcode' => $codeScope->rulesForBarcode(country: $codeScope->countryOfProduct($product), sellerId: (int) $product->user_id, ignoreProductId: $product->id),
            'images' => [new StoredFileNames()],
            'thumbnail' => [new StoredFileNames()],
            'color_image' => [new StoredFileNames()],
            'digital_file_ready' => [new StoredFileNames()],
            'meta_image' => [new StoredFileNames()],
        ] + PostedProductFigures::rules(fields: array_keys($request->all())), [
            'name.required' => translate('Product name is required!'),
            'category_id.required' => translate('category is required!'),
            'digital_product_type.required_if' => translate('digital_product_type_is_required!'),
            'unit.required_if' => translate('Unit is required!'),
            // The add half's sentence: `Product code sku is required!` is in no language file in any locale, so it was manufactured
            // from its key and filed into `new-messages.php` on the first refusal.
            'code.required' => translate('Code is required!'),
            'code.min' => translate('code_with_a_minimum_length_requirement_of_6_characters'),
            'code.max' => translate('please_ensure_your_code_does_not_exceed_20_characters'),
            'minimum_order_qty.required' => translate('The minimum order quantity is required!'),
            'minimum_order_qty.min' => translate('The minimum order quantity must be positive!'),
        ]);

        app(ProductVariantSku::class)->guard(validator: $validator, request: $request, country: $codeScope->countryOfProduct($product), ignoreProductId: (int) $product->id);
        app(WhatACategoryAsksOfAProduct::class)->guard(validator: $validator, request: $request, productId: (int) $product->id);

        $validator->after($this->brandClaimGuard($request, $seller));
        $validator->after(static function (ValidatorInstance $validator) use ($product, $request): void {
            $refusal = app(ShelfCountedByHand::class)->refusalOfTheForm(product: $product, form: $request);
            if ($refusal !== null) {
                $validator->errors()->add('current_stock', ShelfCountedByHand::inWords($refusal));
            }
        });

        $this->refuseWhatBothOfThisApisProductFormsRefuse(request: $request, validator: $validator);

        // Every write below indexes the posted text lists by the position of the asked locale in `lang`, so a `lang` that is not
        // a list of language codes is a 500 or a half-written product rather than a refusal -- the shapes, and what each one does
        // today, are measured in {@see \App\Services\Catalog\TheLocaleListAProductFormPosts}. Answered here, where the list is
        // first needed, and not at this method's own refusal return, which stands below the indexing.
        if (app(TheLocaleListAProductFormPosts::class)->listPostedIn($request['lang']) === null) {
            $validator->errors()->add('lang', app(TheLocaleListAProductFormPosts::class)->theRefusalForAListThatIsNotOne());

            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $requestLanguage = json_decode($request['lang'], true);
        $requestName = json_decode($request['name'], true);
        $requestDescription = json_decode($request['description'], true);
        $requestColors = json_decode($request['colors'], true);
        $requestImages = json_decode($request['images'], true);
        $requestColorImages = json_decode($request['color_image'], true);
        $requestTags = json_decode($request['tags'], true);
        $requestChoiceArray = json_decode($request['choice'], true);
        $requestChoiceNo = json_decode($request['choice_no'], true);
        $requestChoiceAttributes = json_decode($request['choice_attributes'], true);

        $modifiedColors = [];
        foreach ($requestColors as $color) {
            $modifiedColors[] = str_replace('#', '', $color);
        }

        $modifiedColorImages = [];
        $modifiedColorImagePath = [];
        foreach ($requestColorImages as $colorImage) {
            if ($colorImage['color'] !== null && !in_array($colorImage['color'], $modifiedColors)) {
                $colorImage['color'] = null;
            }
            $modifiedColorImages[] = $colorImage;
            $modifiedColorImagePath[] = $colorImage['image_name'];
        }

        foreach ($requestImages as $requestImage) {
            if ($requestImage['image_name'] !== null && !in_array($requestImage['image_name'], $modifiedColorImagePath)) {
                $modifiedColorImages[] = [
                    'color' => null,
                    'image_name' => $requestImage['image_name'],
                    'storage' => $requestImage['storage'] ?? 'public',
                ];
            }
        }

        $allImagesData = [];
        foreach ($modifiedColorImages as $image) {
            $allImagesData[] = [
                'image_name' => $image['image_name'],
                'storage' => $image['storage'],
            ];
        }

        $productArray = ReorderPoint::attributes(form: $request) + [
            'user_id' => $seller->id,
            'added_by' => 'seller',
            'name' => $requestName[array_search(Helpers::default_lang(), $requestLanguage)]
        ];
        $category = [];

        if ($request->category_id != null) {
            $category[] = [
                'id' => $request['category_id'],
                'position' => 1,
            ];
        }
        if ($request->sub_category_id != null) {
            $category[] = [
                'id' => $request->sub_category_id,
                'position' => 2,
            ];
        }
        if ($request->sub_sub_category_id != null) {
            $category[] = [
                'id' => $request->sub_sub_category_id,
                'position' => 3,
            ];
        }

        $productArray += [
            'category_ids' => json_encode($category),
            'category_id' => $request['category_id'],
            'sub_category_id' => $request['sub_category_id'],
            'sub_sub_category_id' => $request['sub_sub_category_id'],
            'brand_id' => $request['product_type'] == "physical" ? ($request['brand_id'] ?? null) : null,
            'unit' => $request['product_type'] == 'physical' ? $request['unit'] : null,
            'product_type' => $request['product_type'],
            'digital_product_type' => $request['product_type'] == 'digital' ? $request['digital_product_type'] : null,
            'code' => $request->code,
            'minimum_order_qty' => $request['minimum_order_qty'],
            'details' => $requestDescription[array_search(Helpers::default_lang(), $requestLanguage)],
            'images' => json_encode($allImagesData),
            'color_image' => json_encode($modifiedColorImages),
            'thumbnail' => $request->thumbnail,
            'thumbnail_storage_type' => $product->thumbnail == $request->thumbnail ? $product->thumbnail_storage_type : $storage,
        ];

        // An app from before the barcode names none, and leaves the one that is kept alone.
        if ($request->has('barcode')) {
            $productArray['barcode'] = $request['barcode'] ?: null;
        }

        if ($request->product_type == 'digital') {
            if ($request->digital_product_type == 'ready_product' && $request->digital_file_ready) {
                $this->refuseAReadyDigitalFileTheInstallationWillNotTake(request: $request, validator: $validator);
                $productArray += [
                    'digital_file_ready' => $request->digital_file_ready,
                    'digital_file_ready_storage_type' => $storage,
                ];
            } elseif (($request->digital_product_type == 'ready_after_sell') && $product->digital_file_ready) {
                $productArray += [
                    'digital_file_ready' => null,
                ];
            }

            if ($request->has('extensions_type') && $request->has('digital_product_variant_key')) {
                $productArray += [
                    'digital_file_ready' => null,
                ];
            }
        } elseif ($request->product_type == 'physical' && $product->digital_file_ready) {
            $productArray += [
                'digital_file_ready' => null,
            ];
        }

        if ($request->has('colors_active') && $request->has('colors') && count($requestColors) > 0) {
            $productArray += [
                'colors' => $request->product_type == 'physical' ? json_encode($requestColors) : json_encode([]),
            ];
        } else {
            $colors = [];
            $productArray += [
                'colors' => $request->product_type == 'physical' ? json_encode($colors) : json_encode([]),
            ];
        }

        $choice_options = $this->sellerFormVariants->attributesPostedFor(
            request: $request,
            attributeNumbers: $requestChoiceNo,
            titles: $requestChoiceArray,
        );
        $productArray += [
            'choice_options' => $request->product_type == 'physical' ? json_encode($choice_options) : json_encode([]),
        ];

        // Moved up from below the variation loop. The loop sums the posted per-variant quantities, and it did that BEFORE this
        // refusal was returned, so `qty_Red = 'banana'` was `Unsupported operand types: int + string` -- a 500 -- however the
        // rules read. Nothing between here and where this stood registers anything further on the validator, so the refusal
        // is the same refusal; it is only produced before the figures are added up instead of after.
        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $variants = $this->sellerFormVariants->variantsPostedFor(
            request: $request,
            colors: $requestColors,
            attributeNumbers: $requestChoiceNo,
        );
        $variations = $variants['variations'];
        $stock_count = $variants['stock_count'];

        $digitalFileOptions = self::getDigitalVariationOptions(request: $request);
        $digitalFileCombinations = self::getDigitalVariationCombinations(arrays: $digitalFileOptions);

        $productArray += [
            'variation' => $request->product_type == 'physical' ? json_encode($variations) : json_encode([]),
            'unit_price' => $this->amountAsStored(typed: $request->unit_price),
            'discount' => $request->discount_type == 'flat' ? $this->amountAsStored(typed: $request->discount) : $request->discount,
            'discount_type' => $request->discount_type,
            'attributes' => $request->product_type == 'physical' ? json_encode($requestChoiceAttributes) : json_encode([]),
            // `$request->current_stock` stood here, discarding the `$stock_count` computed twenty lines up: the same
            // divergence as seller API v2's edit, and the same remedy. The add path of this controller writes the sum.
            'current_stock' => $request->product_type == 'physical' ? $stock_count : 999999999,
            'meta_title' => '',
            'meta_description' => '',
            'shipping_cost' => $request->product_type == 'physical' ? (getWebConfig(name: 'product_wise_shipping_cost_approval') == 1 ? $product->shipping_cost : $this->amountAsStored(typed: $request->shipping_cost)) : 0,
            'multiply_qty' => ($request->product_type == 'physical') ? ($request->multiplyQTY == 1 ? 1 : 0) : 0,

            'digital_product_file_types' => $request->has('extensions_type') ? json_decode($request['extensions_type'], true) : [],
            'digital_product_extensions' => $digitalFileCombinations,
        ];

        if (getWebConfig(name: 'product_wise_shipping_cost_approval') == 1 && ($product->shipping_cost != $this->amountAsStored(typed: $request->shipping_cost)) && ($request->product_type == 'physical')) {
            $productArray += [
                'temp_shipping_cost' => $this->amountAsStored(typed: $request->shipping_cost),
                'is_shipping_cost_updated' => 0,
            ];
        }

        if ($request->has('meta_image')) {
            $productArray += [
                'meta_image' => null,
            ];
        }

        if ($request->file('preview_file')) {
            $productArray += [
                'preview_file' => $this->updateFile(dir: 'product/preview/', oldImage: $product['preview_file'], format: $request['preview_file']->getClientOriginalExtension(), image: $request['preview_file'], fileType: 'file'),
                'preview_file_storage_type' => $storage,
            ];
        }

        $productArray += [
            'video_provider' => 'youtube',
            'video_url' => $request['video_url'] ?? '',
        ];

        if ($product['request_status'] == 2) {
            $productArray += [
                'request_status' => 0,
            ];
        }

        // Through the model, as the panel saves it: the price history, the search and the notices of the stock listen to the model.
        app(ShelfCountedByHand::class)->saveTheForm(
            productId: $id,
            update: $productArray,
            form: $request,
            write: fn (array $columns): bool => $this->productRepo->update(id: $id, data: $columns),
        );
        ShelfAsTheFormOpened::remember(product: Product::withoutGlobalScopes()->findOrFail($id), sellerId: $seller->id);

        $this->updateProductAuthorAndPublishingHouse(request: $request, product: $product);
        self::getDigitalProductUpdateProcess($request, $product);

        $ProductSeo = ProductSeo::where(['product_id' => $product['id']])->first();
        if ($ProductSeo) {
            ProductSeo::find($ProductSeo['id'])->update(self::getProductSEOData(request: $request, product: $product));
        } else {
            ProductSeo::create(self::getProductSEOData(request: $request, product: $product));
        }

        $tag_ids = [];
        if ($requestTags) {
            foreach ($requestTags as $key => $value) {
                $tag = Tag::firstOrNew(
                    ['tag' => trim($value)]
                );
                $tag->save();
                $tag_ids[] = $tag->id;
            }
        }
        $product->tags()->sync($tag_ids);

        // The row's own `name` and `details` are written from the `Helpers::default_lang()` index a few lines above, as they are in
        // this api's add half, so the locale this loop must SKIP is that one and not the literal `en` it named before. On an api
        // request `Helpers::default_lang()` is the locale the seller's app asked in, so wherever that was not English the add half
        // wrote an `en` translation row and this loop then skipped it: the seller's edit to the English text was answered as saved
        // and never reached the reader, who is served the translation row in preference to the column.
        foreach ($requestLanguage as $index => $key) {
            if ($requestName[$index] && $key != Helpers::default_lang()) {
                Translation::updateOrInsert(
                    [
                        'translationable_type' => 'App\Models\Product',
                        'translationable_id' => $product->id,
                        'locale' => $key,
                        'key' => 'name'
                    ],
                    ['value' => $requestName[$index]]
                );
            }
            if ($requestDescription[$index] && $key != Helpers::default_lang()) {
                Translation::updateOrInsert(
                    [
                        'translationable_type' => 'App\Models\Product',
                        'translationable_id' => $product->id,
                        'locale' => $key,
                        'key' => 'description'
                    ],
                    ['value' => $requestDescription[$index]]
                );
            }
        }

        $updatedProduct = $this->productRepo->getFirstWhere(params: ['id' => $product['id']]);
        $this->updateRestockRequestListAndNotify(product: $oldProductData, updatedProduct: $updatedProduct);
        $this->stockClearanceProductService->deactivateWhenTheDiscountNowExceedsTheLowestPrice(product: $updatedProduct);

        $taxVatIds = $product?->taxVats?->pluck('tax_id')->toArray() ?? [];
        $this->getUpdateTaxData(
            taxableType: \App\Models\Product::class,
            taxableId: $product['id'],
            taxIds: json_decode($request['tax_ids'] ?? '[]', true) ?? [],
            oldTaxIds: $taxVatIds
        );

        return response()->json(['message' => translate('Successfully_product_updated!')], 200);
    }
    public function getProductSEOData(object $request, object|null $product = null): array
    {
        return [
            "product_id" => $product['id'],
            "title" => $request['meta_title'] ?? ($product ? $product['meta_title'] : null),
            "description" => $request['meta_description'] ?? ($product ? $product['meta_description'] : null),
            ...RulesForSearchEngines::sentIn(request: $request, kept: $product?->seoInfo),
            "image" => $request->meta_image ?? ($product ? ($product->seoInfo->image ?? $product['meta_image']) : null),
            "created_at" => now(),
            "updated_at" => now(),
        ];
    }

    public function getDigitalProductUpdateProcess($request, $product): void
    {
        if ($request->has('digital_product_variant_key') && !$request->hasFile('digital_file_ready')) {
            $getAllVariation = DigitalProductVariation::where(['product_id' => $product['id']])->get();
            $getAllVariationKey = $getAllVariation->pluck('variant_key')->toArray();
            $getRequestVariationKey = json_decode($request['digital_product_variant_key'], true);
            $differenceFromDB = array_diff($getAllVariationKey, $getRequestVariationKey);
            $differenceFromRequest = array_diff($getRequestVariationKey, $getAllVariationKey);
            $newCombinations = array_merge($differenceFromDB, $differenceFromRequest);

            foreach ($newCombinations as $newCombination) {
                if (in_array($newCombination, $getRequestVariationKey)) {
                    $uniqueKey = strtolower(str_replace('-', '_', $newCombination));
                    $fileItem = $request->file('digital_files_' . $uniqueKey);
                    $uploadedFile = '';
                    if ($fileItem) {
                        $uploadedFile = $this->digitalFiles->store(file: $fileItem);
                    }
                    DigitalProductVariation::insert([
                        'product_id' => $product['id'],
                        'variant_key' => $getRequestVariationKey[$uniqueKey],
                        'sku' => json_decode($request['digital_product_sku'], true)[$uniqueKey],
                        'price' => $this->digitalVariantPrice(request: $request, uniqueKey: $uniqueKey),
                        'file' => $uploadedFile,
                    ]);
                }
            }

            foreach ($differenceFromDB as $variation) {
                $variation = DigitalProductVariation::where(['product_id' => $product['id'], 'variant_key' => $variation])->first();
                if ($variation) {
                    DigitalProductVariation::where(['id' => $variation['id']])->delete();
                }
            }

            foreach ($getAllVariation as $variation) {
                if (in_array($variation['variant_key'], $getRequestVariationKey)) {
                    $uniqueKey = strtolower(str_replace('-', '_', $variation['variant_key']));
                    $fileItem = $request->file('digital_files_' . $uniqueKey);
                    $uploadedFile = $variation['file'] ?? '';
                    $variation = DigitalProductVariation::where(['product_id' => $product['id'], 'variant_key' => $variation['variant_key']])->first();
                    if ($fileItem) {
                        $uploadedFile = $this->digitalFiles->store(file: $fileItem);
                    }
                    DigitalProductVariation::where(['product_id' => $product['id'], 'variant_key' => $variation['variant_key']])->update([
                        'variant_key' => $getRequestVariationKey[$uniqueKey],
                        'sku' => json_decode($request['digital_product_sku'], true)[$uniqueKey],
                        'price' => $this->digitalVariantPrice(request: $request, uniqueKey: $uniqueKey),
                        'file' => $uploadedFile,
                    ]);
                }

                if ($request['product_type'] == 'physical' || $request['digital_product_type'] == 'ready_after_sell') {
                    $variation = DigitalProductVariation::where(['product_id' => $product['id'], 'variant_key' => $variation['variant_key']])->first();
                    if ($variation && $variation['file']) {
                        DigitalProductVariation::where(['id' => $variation['id']])->update(['file' => '']);
                    }
                    if ($request['product_type'] == 'physical') {
                        $variation->delete();
                    }
                }
            }
        } else {
            DigitalProductVariation::where(['product_id' => $product['id']])->delete();
        }
    }

    public function updateProductQuantity(Request $request): JsonResponse
    {
        // Scoped to the caller's own shop. Looked up by id alone, this accepted any product id in
        // the marketplace: a seller could set a rival's stock to zero and take their listings out of
        // the search results. Ownership is proved by the WHERE clause, never by the id in the body.
        $product = $this->productOfThisShop(request: $request, products: Product::query(), id: $request['product_id']);
        // The shelf is a whole number of units, asked by the one judge the restock twin below asks, in the place this method
        // already refuses. This door asked NOTHING: it is the only one of the four that stored a negative, and a posted -5
        // became a shelf of minus five units.
        $units = ShelfQuantity::unitsOnTheShelf($request['current_stock']);
        if ($product && $units !== null) {
            $refusal = app(ShelfCountedByHand::class)->set(productId: $product['id'], units: $units, variation: $request['variation'], opened: ShelfAsTheFormOpened::sentWith(form: $request));
            if ($refusal !== null) {
                return response()->json(['message' => ShelfCountedByHand::inWords($refusal)], 403);
            }
            $updatedProduct = $this->productRepo->getFirstWhere(params: ['id' => $request['product_id']]);
            $this->updateRestockRequestListAndNotify(product: $product, updatedProduct: $updatedProduct);

            return response()->json(['message' => translate('successfully_product_updated')], 200);
        }
        return response()->json(['message' => translate('update_fail')], 403);
    }

    public function status_update(Request $request):JsonResponse
    {
        $product = $this->productOfThisShop(request: $request, products: Product::withCount('reviews'), id: $request->id);
        if (!$product) {
            return response()->json(['message' => translate('invalid_prodcut')], 403);
        }
        if ((int) $request->status === 1 && $suspension = app(ProductSuspension::class)->refusal(productId: $product->id)) {
            return response()->json(['message' => $suspension], 403);
        }
        $product->status = $request->status;
        $product->save();

        return response()->json([
            'success' => translate('status_update_successfully'),
        ], 200);
    }

    public function delete(Request $request, $id):JsonResponse
    {
        $product = Product::withCount('reviews')->ofSeller(sellerId: $request->seller->id)->find($id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        $product = $this->productOfThisShop($request, Product::withCount('reviews'), $id);

        if ($product === null) {
            return $this->productNotFound();
        }
        if (!app(ProductArchive::class)->keepIfSold(product: $product)) {
            foreach (json_decode($product['images'], true) as $image) {
                $imageName = is_string($image) ? $image : $image['image_name'];
                $this->deleteFile('/product/' . $imageName);
            }
            $this->deleteFile('/product/thumbnail/' . $product['thumbnail']);
            $this->productService->deletePreviewFile(product: $product);
        }
        $product->delete();
        FlashDealProduct::where(['product_id' => $id])->delete();
        DealOfTheDay::where(['product_id' => $id])->delete();
        cacheRemoveByType(type: 'products');
        return response()->json(['message' => translate('successfully_product_deleted!')], 200);
    }

    public function barcode_generate(Request $request, ProductBarcodeSheetService $barcodeSheetService): JsonResponse
    {
        $request->validate([
            'id' => 'required',
            'quantity' => 'required',
        ], [
            'id.required' => translate('Product_ID_is_required!'),
            'quantity.required' => translate('Barcode quantity is required'),
        ]);

        // One rule for how many labels a sheet prints, and it is the service's, asked of the field that decides it.
        // `$request['limit'] > 270` was a second copy of the same ceiling applied to the WRONG field. `limit` is read
        // nowhere else in this method -- `quantity` is the only figure it uses -- so the clause could not refuse a sheet
        // that was too long. What it could do is refuse a correct one: `'banana' > 270` is TRUE in PHP 8 (the int is cast
        // to a string and 'b' sorts above '2'), so a caller that sent `limit` with any non-numeric value was answered
        // "You can not generate more than 270 barcode" with a valid quantity of 24, about a figure it had not sent.
        if (!$barcodeSheetService->isAllowedQuantity(quantity: $request['quantity'])) {
            return response()->json(['code' => 403, 'message' => 'You can not generate more than 270 barcode'], 403);
        }
        $product = $this->productOfThisShop(request: $request, products: Product::withCount('reviews'), id: $request->id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        $quantity = $request->quantity ?? 30;

        if (isset($product->code)) {
            return response()->json($barcodeSheetService->getLink(product: $product, quantity: $quantity));
        } else {
            return response()->json(['message' => translate('Please update product code!')], 203);
        }

    }

    public function top_selling_products(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;

        $topSellProducts = $this->productRepo->getTopSellList(
            filters: [
                'added_by' => 'seller',
                'seller_id' => $seller['id'],
                'request_status' => 1
            ],
            whereIn: $this->theGrantAsAWhereIn(sellerId: $seller['id']),
            relations: ['rating', 'orderDetails', 'refundRequest'],
            withCount: ['reviews' => 'reviews'],
            dataLimit: PagedList::sizeOrTheShopsDefault($request['limit']),
            offset: PagedList::pageCountedFromOne($request['offset']),
        );

        $collection = [];
        foreach ($topSellProducts as $topSellProduct) {
            $product = [
                'product_id' => $topSellProduct['id'],
                'count' => (string)($topSellProduct['order_details_count'] ?? 0),
                'product' => Helpers::product_data_formatting($this->withItsCurrency(product: $topSellProduct), false),
            ];
            $collection[] = $product;
        }

        return response()->json([
            'total_size' => $topSellProducts->total(),
            'limit' => $request['limit'],
            'offset' => $request['offset'],
            'products' => $collection
        ], 200);
    }

    public function most_popular_products(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page. `nullable` and not `required`, for the reason `top_delivery_man` gives: this route
            // has never asked for either field and a call that sends neither works today. Unbounded, a word was a TypeError
            // and a size below zero a bare OFFSET no engine parses (PagedList).
            'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;

        $products = $this->productRepo->getTopRatedList(
            filters: [
                'user_id' => $seller['id'],
                'added_by' => 'seller',
                'request_status' => 1
            ],
            whereIn: $this->theGrantAsAWhereIn(sellerId: $seller['id']),
            relations: ['rating', 'tags', 'clearanceSale' => function ($query) {
                return $query->active();
            }],
            // Both figures through their owner. The page size was `(int)($request['limit'] ?? getWebConfig(...))`, which is 0
            // on a shop that has never written the setting, and a `LengthAwarePaginator` divides the total by its page size.
            // The page was `(int)$request['offset'] ?? 1`, where the cast binds first: `(int) null` is 0, `0 ?? 1` is 0
            // because `??` tests only for null, and page 0 is `slice(-$perPage)` -- the LAST page, answered to a caller that
            // asked for no page at all.
            dataLimit: PagedList::sizeOrTheShopsDefault($request['limit']),
            offset: PagedList::pageCountedFromOne($request['offset']),
        );

        $products->each(fn (Product $product): Product => $this->withItsCurrency(product: $product));
        $productsFinal = Helpers::product_data_formatting($products, true);

        return response()->json([
            'total_size' => $products->total(),
            'limit' => $request['limit'],
            'offset' => $request['offset'],
            'products' => $productsFinal
        ], 200);
    }

    public function top_delivery_man(Request $request):JsonResponse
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
        $delivery_men = DeliveryMan::with(['rating' => fn ($query) => $this->sellerMarkets->narrowByOrder($query->getQuery()), 'orders' => function ($query) {
            // GROUP BY, because this select counts. Without it the statement mixes COUNT() with a plain column and no grouping,
            // which a server running ONLY_FULL_GROUP_BY -- MySQL 8's own default -- refuses with 1140 and the endpoint answers
            // 500; a lenient server answers ONE row holding the total across every delivery man the eager load asked about, so
            // one driver carried everybody's count and the rest carried none. The sibling `rating` relation on the model has
            // grouped by this column since it was written.
            $query->select('delivery_man_id', DB::raw('COUNT(delivery_man_id) as count'))->groupBy('delivery_man_id');
            $this->sellerMarkets->narrowOrders($query->getQuery());
        }])
            ->withCount(['deliveredOrders' => fn ($query) => $this->sellerMarkets->narrowOrders($query)])
            ->whereHas('deliveredOrders', function ($query) use ($seller) {
                $this->sellerMarkets->narrowOrders($query->where(['seller_is' => 'seller', 'seller_id' => $seller['id']])->whereNotNull('delivery_man_id'));
            })
            ->where(['seller_id' => $seller['id']])
            ->when(!empty($request['search']), function ($query) use ($request) {
                $key = searchTerms($request['search']);
                $query->where(function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->orWhere('f_name', 'like', "%{$value}%")
                            ->orWhere('l_name', 'like', "%{$value}%");
                    }
                });
            })
            ->orderByDesc('delivered_orders_count')
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data = array();
        $data['total_size'] = $delivery_men->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['delivery_man'] = $delivery_men->items();
        return response()->json($data, 200);
    }

    public function review_list(Request $request, $product_id):JsonResponse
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

        $product = Product::withCount('reviews')->ofSeller(sellerId: $request->seller->id)->find($product_id);
        if (!$product) {
            return $this->recordNotFound(code: 'product', message: 'product_not_found');
        }
        $product = $this->productOfThisShop($request, Product::withCount('reviews'), $product_id);

        if ($product === null) {
            return $this->productNotFound();
        }
        $average_rating = count($product->rating) > 0 ? number_format($product->rating[0]->average, 2, '.', ' ') : 0;
        $reviews = Review::with(['customer', 'product', 'reply'])->where(['product_id' => $product_id])
            ->latest('updated_at')
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $rating_group_count = Review::where(['product_id' => $product_id])
            ->select('rating', DB::raw('count(*) as total'))
            ->groupBy('rating')
            ->get();

        $data = array();
        $data['total_size'] = $reviews->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['group-wise-rating'] = $rating_group_count;
        $data['average_rating'] = $average_rating;
        $data['reviews'] = $reviews->items();

        return response()->json($data, 200);
    }

    public function get_categories(Request $request):JsonResponse
    {
        $categories = Category::with(['childes.childes', 'childes' => function ($query) {
            $query->with(['childes' => function ($query) {
                $query->withCount(['subSubCategoryProduct'])->where('position', 2);
            }])->withCount(['subCategoryProduct'])->where('position', 1);
        }])
            ->where('position', 0)
            ->priority()
            ->get();

        return response()->json($categories, 200);

    }

    public function takeBackTheChange(Request $request, int $id): JsonResponse
    {
        return $this->changes->withdraw(productId: $id, sellerId: (int) $request->seller->id)
            ? response()->json(['message' => translate('the_change_was_taken_back_the_product_stays_as_customers_see_it')])
            : $this->recordNotFound(code: 'product', message: 'product_not_found');
    }

    /** A form goes on from what its seller wrote last. An app that knows of a waiting change asks for the product `as=asked`; every other gets it as it is on sale. */
    private function asItsFormWantsIt(Request $request, Product $product): Product
    {
        $change = $request->input('as') === 'asked' ? $this->changeAsRead->lastOf($product->id) : null;

        return $change?->state === ProductChange::WAITING ? $this->changeAsRead->product(product: $product, change: $change) : $product;
    }

    /** Tells of each product what its seller asked to change and what was answered; null where nothing is open. */
    private function withTheirChanges(Collection $products): void
    {
        $changes = $this->changeAsRead->lastOfEach($products->pluck('id')->all());
        foreach ($products as $product) {
            $product->waiting_change = isset($changes[$product->id]) ? $this->changeAsRead->of($changes[$product->id]) : null;
        }
    }

    public function deleteImage(Request $request):JsonResponse
    {
        // Scoped to the seller asking AND to their markets. Found by id alone, this deleted images from any seller's
        // product — and a product that did not exist fatalled on the next line instead of answering. The shop clause alone
        // then left the markets open: the one finder is what asks both halves of the question (K-09).
        $product = $this->productOfThisShop(request: $request, products: Product::withCount('reviews'), id: $request['id']);

        if (!$product) {
            return response()->json(['errors' => [
                ['code' => 'product', 'message' => translate('product_not_found')],
            ]], 404);
        }

        $array = [];
        if (count(json_decode($product['images']) ?? []) < 2) {
            return response()->json(['message' => translate('you_can_not_delete_all_images')], 403);
        }
        $colors = json_decode($product['colors']);
        $color_image = json_decode($product['color_image']);
        $color_image_arr = [];
        if ($colors && $color_image) {
            foreach ($color_image as $img) {
                if (!$this->productService->isRemovedColorImage(entry: $img, color: $request['color'], name: $request['name'])) {
                    $color_image_arr[] = [
                        'color' => $img->color != null ? $img->color : null,
                        'image_name' => $img->image_name,
                        'storage' => $img?->storage ?? 'public',
                    ];
                } else {
                    if (is_string($img->image_name ?? null) && !$this->changes->keepsThePictures()) {
                        $this->deleteFile('/product/' . $img->image_name);
                    }
                    if ($img->color != null) {
                        $color_image_arr[] = [
                            'color' => $img->color,
                            'image_name' => null,
                        ];
                    }
                }
            }
        }

        foreach (json_decode($product['images']) as $image) {
            $imageName = $image->image_name ?? $image;
            if ($imageName !== $request['name']) {
                array_push($array, $image);
            } elseif (!$this->changes->keepsThePictures()) {
                $this->deleteFile('/product/' . $imageName);
            }
        }
        $product->update([
            'images' => json_encode($array),
            'color_image' => json_encode($color_image_arr),
        ]);

        return response()->json(translate('product_image_removed_successfully'), 200);
    }

    public function getStockLimitStatus(Request $request):JsonResponse
    {
        $seller = $request->seller;
        $filters = [
            'added_by' => 'seller',
            'product_type' => 'physical',
            'request_status' => 1,
            'user_id' => $seller->id,
        ];

        $stockLimit = ($seller['stock_limit'] ?? 0) <= 0 ? getWebConfig(name: 'stock_limit') : $seller['stock_limit'];
        // The same bound the stock-out list carries. This screen answers the WHOLE ROW when exactly one product is below the
        // limit, so with no bound a single low product in an ungranted market was handed over in full (K-09).
        $products = ReorderPoint::lowOnly(products: $this->sellerMarkets->narrowToTheWorkingMarket(Product::where($filters)), belowTheShops: (int) $stockLimit)
            ->get();
        if ($products->count() == 1) {
            return response()->json(['status' => 'one_product', 'product_count' => 1, 'product' => $products->first()], 200);
        } else {
            return response()->json(['status' => 'multiple_product', 'product_count' => $products->count()], 200);
        }
    }

    public function deletePreviewFile(Request $request): JsonResponse
    {
        // Scoped to the seller asking AND to their markets. Found by id alone, this cleared the preview file on any
        // seller's product; by the shop clause alone, on any market's. `withoutGlobalScope('translate')` is what the
        // repository method this replaced applied, kept so the row is read exactly as it was.
        $product = $this->productOfThisShop(
            request: $request,
            products: Product::withoutGlobalScope('translate'),
            id: $request['product_id'],
        );

        if (!$product) {
            return response()->json(['errors' => [
                ['code' => 'product', 'message' => translate('product_not_found')],
            ]], 404);
        }

        $this->productService->deletePreviewFile(product: $product);
        $this->productRepo->update(id: $request['product_id'], data: ['preview_file' => null]);
        return response()->json([
            'status' => 1,
            'message' => translate('Preview_file_deleted')
        ]);
    }

    public function getDigitalProductsAuthorList(Request $request): JsonResponse
    {
        $authors = ProductManager::getProductAuthorList();
        return response()->json($authors->values());
    }

    public function getDigitalPublishingHouseList(Request $request): JsonResponse
    {
        $publishingHouseList = ProductManager::getPublishingHouseList();
        return response()->json($publishingHouseList->values());
    }

    public function getRestockRequestList(Request $request): JsonResponse
    {
        $seller = $request->seller;

        $filters = [
            'added_by' => 'seller',
            'seller_id' => $seller->id,
            'category_id' => $request['category_id'],
            'brand_ids' => $request['brand_ids'] ? json_decode($request['brand_ids']) : [],
            'product_ids' => $this->productIdsInTheWorkingMarket(sellerId: $seller->id),
        ];

        $startDate = !empty($request['restock_start_date']) ? Carbon::parse($request['restock_start_date'])->startOfDay() : null;
        $endDate = !empty($request['restock_end_date']) ? Carbon::parse($request['restock_end_date'])->endOfDay() : null;

        $restockProducts = $this->restockProductRepo->getListWhereBetween(
            orderBy: ['updated_at' => 'desc'],
            searchValue: requestString('search') ?: null,
            filters: $filters,
            relations: ['product'],
            whereBetween: 'created_at',
            whereBetweenFilters: $startDate && $endDate ? [$startDate, $endDate] : [],
            // `int|string $dataLimit` is not nullable, and `getWebConfig()` answers null for a setting never written, so this
            // was a TypeError on a shop that has not configured a page size. The page is asked for through the same owner, so
            // the figure the answer echoes below is the figure the query used.
            dataLimit: PagedList::sizeOrTheShopsDefault($request['limit']),
            offset: PagedList::pageCountedFromOne($request['offset']),
        );

        $restockProducts->map(function ($data) {
            $data->variant_keys = $this->restockProductRepo->getListWhere(filters: ['product_id' => $data['product_id']], dataLimit: 'all')?->pluck('variant')->toArray() ?? [];
            $data->product = Helpers::product_data_formatting($data->product ? $this->withItsCurrency(product: $data->product) : null, false);
            return $data;
        });

        return response()->json([
            'total_size' => $restockProducts->total(),
            'limit' => PagedList::sizeOrTheShopsDefault($request['limit']),
            'offset' => PagedList::pageCountedFromOne($request['offset']),
            'data' => $restockProducts->items(),
        ], 200);
    }

    public function deleteRestockRequest(Request $request): JsonResponse
    {
        // restock_products has no seller column: the request is the seller's when its product is.
        $restockProduct = $this->restockProductRepo->getFirstWhere(params: ['id' => $request['id']]);
        if (!$restockProduct || !$this->ownsProduct(request: $request, productId: $restockProduct['product_id'])) {
            return $this->recordNotFound(code: 'restock_request', message: 'restock_request_not_found');
        }

        $this->restockProductRepo->delete(params: ['id' => $restockProduct['id']]);
        $this->restockProductCustomerRepo->delete(params: ['restock_product_id' => $restockProduct['id']]);
        return response()->json([
            'message' => translate('product_restock_removed_successfully')
        ], 200);
    }

    public function updateRestockQuantity(Request $request): JsonResponse
    {
        // Same scoping as updateProductQuantity, and for the same reason: the restock screen is a
        // second door onto the same write.
        $product = $this->productOfThisShop(request: $request, products: Product::query(), id: $request['product_id']);

        // `$request['current_stock'] >= 0` refused a negative and nothing else: `'banana' >= 0` is TRUE in PHP 8, so a word
        // reached an INTEGER column -- stored as it stands on SQLite, refused outright by MySQL in strict mode.
        $units = ShelfQuantity::unitsOnTheShelf($request['current_stock']);
        if ($product && $units !== null) {
            $refusal = app(ShelfCountedByHand::class)->set(productId: $product['id'], units: $units, variation: $request['variation'], opened: ShelfAsTheFormOpened::sentWith(form: $request));
            if ($refusal !== null) {
                return response()->json(['message' => ShelfCountedByHand::inWords($refusal)], 403);
            }

            $updatedProduct = $this->productRepo->getFirstWhere(params: ['id' => $request['product_id']]);
            $this->updateRestockRequestListAndNotify(product: $product, updatedProduct: $updatedProduct);

            return response()->json(['message' => translate('successfully_product_updated!')], 200);
        }
        return response()->json(['message' => translate('update_fail!')], 403);
    }

    public function getRestockRequestBrands(Request $request): JsonResponse
    {
        $seller = $request->seller;

        $filters = [
            'added_by' => 'seller',
            'seller_id' => $seller->id,
            'product_ids' => $this->productIdsInTheWorkingMarket(sellerId: $seller->id),
        ];

        $restockRequests = $this->restockProductRepo->getListWhereBetween(
            orderBy: ['updated_at' => 'desc'],
            filters: $filters,
            relations: ['product'],
            dataLimit: 'all',
        );

        $products = $this->productRepo->getListWithScope(whereIn: ['id' => $restockRequests->pluck('product_id')->toArray()], dataLimit: 'all');
        $brands = $this->brandRepo->getListWhereIn(whereIn: ['id' => $products->pluck('brand_id')->toArray()], dataLimit: 'all');

        $brands = $brands->map(function ($brand) use ($restockRequests) {
            $brand->product_count = $restockRequests->filter(function ($restockRequest) use ($brand) {
                return $restockRequest?->product?->brand_id === $brand->id;
            })->count();
            return $brand;
        });

        return response()->json([
            'brands' => $brands,
        ], 200);
    }

    /**
     * Whether this token reaches the product it names at all: the shop's, and its markets' (K-09).
     *
     * The same question {@see productOfThisShop()} answers, for the two endpoints that need only the answer and not the row.
     * It asked the shop clause alone, so a token granted one market was told it owned a product of every other market the shop
     * trades in -- and both callers then wrote: one cleared a digital file, the other deleted a restock request.
     */
    private function ownsProduct(Request $request, mixed $productId): bool
    {
        return $this->sellerMarkets
            ->narrowQuery(Product::ofSeller(sellerId: $request->seller->id)->whereKey($productId))
            ->exists();
    }

    /**
     * Refuse a listing under a brand this shop is not entitled to sell — but only once the
     * marketplace has switched enforcement on.
     *
     * Written as a validator clause rather than an early return so the refusal arrives in the same
     * shape as every other one the form already handles, and lands on the brand field where the
     * seller is looking.
     *
     * While enforcement is off this does nothing at all. The mismatches are still found and still
     * reported — the brand detector raises them, with the affected listings counted — which is how a
     * legitimate reseller learns they need paperwork before the day their listings stop working
     * rather than on it.
     */
    /**
     * The fifth refusal both of this controller's product forms make: the ready digital file itself.
     *
     * The same two questions {@see refuseWhatBothOfThisApisProductFormsRefuse} asks of a preview file and of each posted
     * digital file, asked of `digital_file_ready`, and written out twice in the same four lines. It could not travel with the
     * other four: both forms ask it in the middle of building their product row, and those rows are built differently -- the
     * add form assigns into `$productArray`, the edit form unions into it inside a branch of its own -- so only the refusal
     * is shared, and only the refusal moves here.
     *
     * It is also what the first extraction got wrong, usefully: the four-refusal block created `$uploads` and both methods
     * went on reading it HERE, forty lines later, so moving the block left this undefined. Two upload tests said so at once.
     */
    private function refuseAReadyDigitalFileTheInstallationWillNotTake(Request $request, ValidatorInstance $validator): void
    {
        $uploads = app(UploadsAnInstallationWillTake::class);
        $digitalFile = $this->theUploadPostedUnder(request: $request, field: 'digital_file_ready');

        if ($digitalFile instanceof UploadedFile && $uploads->theUploadIsOverTheInstallationsLimit(file: $digitalFile)) {
            $validator->after(fn ($validator) => $validator->errors()->add('files', $uploads->theLimitTheInstallationHas()));
        }
        if ($uploads->theUploadsExtensionIsRefused(file: $digitalFile)) {
            $validator->after(fn ($validator) => $validator->errors()->add('files', $uploads->theRefusalForAnExtensionNoUploadMayCarry()));
        }
    }

    /**
     * The four refusals both of this controller's product forms make, after their own rules and before their figures are read.
     *
     * `add_new` and `updateProduct` each carried these 43 lines, the same code token for token apart from the line-wrapping of
     * one `errors()->add()` call: no tax where the system taxes per product, a preview file over the installation's limit or of a
     * refused extension, the same two questions of every posted digital file, and a selling price its own discount would swallow.
     * The two forms' RULES differ on purpose -- the add form requires `images`, `thumbnail` and the market guard, the edit form
     * bounds `code` against the stored product and ignores its own id -- so what is shared is the refusals and not the rules, and
     * the validator the caller already built is what this takes.
     *
     * Everything here registers through `$validator->after()`, exactly as before, so the refusals are produced when the caller
     * reads `errors()` and in the same order. `$taxData` is read here rather than passed in because both callers read it for
     * nothing else.
     *
     * The panel's two forms make the same four refusals and have their own owner, {@see
     * \App\Http\Requests\Concerns\RefusesWhatBothProductFormsRefuse}: a `FormRequest` trait, where `$this` IS the request. One
     * owner for all four forms would have to take the request as an argument in both places; that is a larger change than this
     * pass, and this method is deliberately the API's own.
     */
    private function refuseWhatBothOfThisApisProductFormsRefuse(Request $request, ValidatorInstance $validator): void
    {
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && !$taxData['is_included'];

        if ($productWiseTax && (!isset($request['tax_ids']) || empty(json_decode($request['tax_ids'], true)))) {
            $validator->after(function ($validator) {
                $validator->errors()->add('tax', translate('Please_add_your_product_tax') . '!');
            });
        }

        $uploads = app(UploadsAnInstallationWillTake::class);
        $previewFile = $this->theUploadPostedUnder(request: $request, field: 'preview_file');
        if ($previewFile instanceof UploadedFile && $uploads->theUploadIsOverTheInstallationsLimit(file: $previewFile)) {
            $validator->after(fn ($validator) => $validator->errors()->add('files', $uploads->theLimitTheInstallationHas()));
        }
        if ($uploads->theUploadsExtensionIsRefused(file: $previewFile)) {
            $validator->after(fn ($validator) => $validator->errors()->add('files', $uploads->theRefusalForAnExtensionNoUploadMayCarry()));
        }

        if ($request['product_type'] == 'digital') {
            foreach ($this->digitalVariantsPosted(request: $request) as $variant) {
                $fileItem = $request->file('digital_files_' . $variant);

                if ($fileItem instanceof UploadedFile) {
                    if ($uploads->theUploadIsOverTheInstallationsLimit(file: $fileItem)) {
                        $validator->after(fn ($validator) => $validator->errors()->add('digital_files', $uploads->theLimitTheInstallationHas()));
                    }
                    if ($uploads->theUploadsExtensionIsRefused(file: $fileItem)) {
                        $validator->after(fn ($validator) => $validator->errors()->add('digital_files', $uploads->theRefusalForAnExtensionNoUploadMayCarry()));
                    }
                }
            }
        }

        $discount = app(TheDiscountAProductFormPosts::class)->amountOff(
            price: $request['unit_price'],
            discount: $request['discount'],
            discountType: $request['discount_type'],
        );

        if ($request['unit_price'] <= $discount) {
            $validator->after(function ($validator) {
                $validator->errors()->add('unit_price', translate('Discount can not be more or equal to the price!'));
            });
        }

        $refusals = [
            'variation_price' => $this->refusalOfThePartsPrices(request: $request),
            'currency' => $this->moneyUnit->refusalOfAmountsSentIn(currency: $request['currency']),
        ];
        foreach (array_filter($refusals) as $field => $sentence) {
            $validator->after(fn ($validator) => $validator->errors()->add($field, $sentence));
        }
    }

    /**
     * What is wrong with the price of a size or of a file beside the discount this form posts, or null.
     *
     * A size is priced in the money it is typed in, as the discount is. A file is priced as the figure its row holds, so a fixed discount is
     * compared with it as the product's row will hold that.
     */
    private function refusalOfThePartsPrices(Request $request): ?string
    {
        $discounts = app(TheDiscountAProductFormPosts::class);
        $type = $request['discount_type'];

        if ($request['product_type'] !== 'digital') {
            $prices = PostedProductFigures::variantPrices(posted: $request->all());

            return $discounts->refusalOfVariantPrices(prices: $prices, discount: $request['discount'], discountType: $type);
        }

        $posted = $request['digital_product_price'];
        $prices = is_string($posted) ? json_decode($posted, true) : null;
        $isAnAmount = $type === 'flat' && is_numeric($request['discount']) && TheStoresExchangeRate::isUsable();

        return $discounts->refusalOfFilePrices(
            prices: is_array($prices) ? $prices : [],
            discount: $isAnAmount ? $this->amountAsStored(typed: $request['discount']) : $request['discount'],
            discountType: $type,
        );
    }

    /**
     * The one product a request names, as this shop's and as its markets' (K-09).
     *
     * One finder behind every read and write of a single product, so a detail, an edit form, a review list, an image list, an
     * update and a delete cannot disagree about which products a token reaches. It narrows what the caller has already built, so
     * each keeps its own eager loads, and answers null for a product of another shop or of a market outside the grant alike: a
     * reader learns that they have no such product, not that one exists somewhere they may not look.
     *
     * A request with no grant — every seller while the switch is off — is narrowed by the shop alone and reads what it always read.
     */
    private function productOfThisShop(Request $request, Builder $products, int|string|null $id): ?Product
    {
        return $this->sellerMarkets
            ->narrowQuery($products->where(['added_by' => 'seller', 'user_id' => $request->seller->id]))
            ->find($id);
    }

    /**
     * The ids of this shop's products of the market this request works in, or null while the request is not narrowed (K-09).
     *
     * The reading itself is {@see SellerMarketScope::productIdsInTheWorkingMarket()}, and why it is null rather than an empty list: the
     * clearance-sale list asks the same question of the same service, so the two surfaces cannot answer it differently. This
     * stays as a name the four call sites below read by.
     *
     * @return list<int>|null
     */
    private function productIdsInTheWorkingMarket(int|string $sellerId): ?array
    {
        return $this->sellerMarkets->productIdsInTheWorkingMarket(sellerId: $sellerId);
    }

    /**
     * The same bound in the vocabulary a repository's `whereIn` takes, and no clause at all while the request is not narrowed.
     *
     * @return array<string, list<int>>
     */
    private function theGrantAsAWhereIn(int|string $sellerId): array
    {
        $ids = $this->productIdsInTheWorkingMarket(sellerId: $sellerId);

        return $ids === null ? [] : ['id' => $ids];
    }

    /** The one answer for a product this token does not reach, whatever the reason. */
    private function productNotFound(): JsonResponse
    {
        return response()->json(['errors' => [
            ['code' => 'product', 'message' => translate('product_not_found')],
        ]], 404);
    }

    /**
     * A product of a narrowed seller is saved in the market they work in, so a request that leaves it unresolved is refused
     * rather than landed in the table default (K-04). It says which market is missing and nothing about the grant.
     *
     * No grant means no guard, so a seller with no markets — every seller while the switch is off — is validated as before.
     */
    private function marketGuard(): callable
    {
        return function ($validator): void {
            $refusal = $this->sellerMarkets->whyItMayNotCreateInAMarket();

            if ($refusal !== null) {
                $validator->errors()->add(SellerMarketScope::REQUEST_FIELD, SellerMarketScope::refusalInWords($refusal));
            }
        };
    }

    /**
     * The product with the currency its amounts are in beside them.
     *
     * Every answer that carries a product's prices says it. The app opens the edit form from any of them, fills its boxes in that money, and names
     * it when it saves ({@see ProductMoneyUnit::refusalOfAmountsSentIn()}).
     */
    private function withItsCurrency(Product $product): Product
    {
        return $product->forceFill($this->moneyUnit->forTheApp(product: $product));
    }

    /** A typed amount as a product row stores it: this API's own conversion, at the decimals of the money in force. */
    private function amountAsStored(mixed $typed): float|int
    {
        return PostedProductFigures::asStored(converted: Convert::usd($typed));
    }

    /** A digital variant's price as its row stores it. The app posts the figure the row holds, so no rate is applied to it here. */
    private function digitalVariantPrice(object $request, string $uniqueKey): mixed
    {
        $posted = json_decode($request['digital_product_price'], true)[$uniqueKey];

        return is_numeric($posted) ? PostedProductFigures::asStored(converted: $posted) : $posted;
    }

    private function brandClaimGuard(object $request, object $seller): callable
    {
        return function ($validator) use ($request, $seller): void {
            $brandId = $request['product_type'] === 'physical' ? ($request['brand_id'] ?? null) : null;

            if (!$brandId) {
                return;
            }

            $registry = app(BrandRegistryService::class);

            if (!$registry->isEnforcing() || $registry->mayList($seller->id, $brandId)) {
                return;
            }

            $validator->errors()->add('brand_id', translate('brand_claim_required_to_list_under_this_brand') . '!');
        };
    }

    /**
     * What a product field holds is either the upload itself or the name of a file uploaded earlier through
     * `upload_digital_product`; a sender who posts anything else -- an array, a number -- carries no extension at all, which is
     * what the six hand-written ladders this replaced answered with an empty string.
     */
    private function theUploadPostedUnder(Request $request, string $field): UploadedFile|string|null
    {
        $posted = $request[$field];

        return $posted instanceof UploadedFile || is_string($posted) ? $posted : null;
    }
}
