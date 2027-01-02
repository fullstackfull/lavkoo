<?php

namespace App\Utils;

use App\Enums\PagedList;
use App\Services\Deals\TheLastPieces;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Payments\PaymentSettlementScope;
use App\Http\Requests\Request;
use App\Models\Cart;
use App\Models\Color;
use App\Models\DigitalProductVariation;
use App\Models\RestockProduct;
use App\Models\Seller;
use App\Models\Shop;
use App\Services\Catalogue\BooksInAList;
use App\Services\Catalogue\PriceAfterDiscount;
use App\Services\Catalogue\PriceFilter;
use App\Services\Catalogue\ProductFilters;
use App\Services\Catalogue\RatingFilter;
use App\Services\Catalogue\SimilarProducts;
use Closure;
use Exception;
use Illuminate\Support\Facades\Request as FacadesRequest;
use App\Models\Author;
use App\Models\Category;
use App\Models\FlashDeal;
use App\Models\CategoryShippingCost;
use App\Models\FlashDealProduct;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\PublishingHouse;
use App\Models\Review;
use App\Models\ShippingMethod;
use App\Models\ShippingType;
use App\Models\StockClearanceProduct;
use App\Models\Translation;
use App\Models\Wishlist;
use App\Services\Identity\GuestIdentifier;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Services\ProductCards\CardsAtAGlance;
use App\Services\ProductCards\OffersInLists;
use App\Services\Search\ProductSearchService;

class ProductManager
{
    private const WHAT_AN_ORDER_GOES_BY = ['products.id', 'products.name', 'products.added_by', 'products.user_id', 'products.product_type', 'products.current_stock', 'products.unit_price', 'products.discount', 'products.discount_type'];

    public static function get_product($id)
    {
        return Product::active()
            ->with(['rating', 'seller.shop', 'tags', 'seoInfo', 'digitalVariation', 'digitalProductAuthors.author', 'digitalProductPublishingHouse.publishingHouse', 'clearanceSale' => function ($query) {
                return $query->active();
            }])
            ->where('id', $id)->first();
    }

    public static function get_latest_products($request, $limit = 10, $offset = 1): array
    {
        $user = Helpers::getCustomerInformation($request);
        $paginator = app(OffersInLists::class)->once(products: Product::active())
            ->with(['rating', 'tags', 'seller.shop', 'flashDealProducts.flashDeal', 'clearanceSale' => function ($query) {
                return $query->active();
            }])
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }])
            ->orderBy('id', 'desc')
            ->paginate($limit, ['*'], 'page', $offset);

        $currentDate = date('Y-m-d H:i:s');
        $paginator?->map(function ($product) use ($currentDate) {
            $flashDealStatus = 0;
            $flashDealEndDate = 0;
            if (count($product->flashDealProducts) > 0) {
                $flashDeal = null;
                foreach ($product->flashDealProducts as $flashDealData) {
                    if ($flashDealData->flashDeal) {
                        $flashDeal = $flashDealData->flashDeal;
                    }
                }
                if ($flashDeal) {
                    $startDate = date('Y-m-d H:i:s', strtotime($flashDeal->start_date));
                    $endDate = date('Y-m-d H:i:s', strtotime($flashDeal->end_date));
                    $flashDealStatus = $flashDeal->status == 1 && (($currentDate >= $startDate) && ($currentDate <= $endDate)) ? 1 : 0;
                    $flashDealEndDate = $flashDeal->end_date;
                }
            }
            $product['flash_deal_status'] = $flashDealStatus;
            $product['flash_deal_end_date'] = $flashDealEndDate;
            return $product;
        });

        return [
            'total_size' => $paginator->total(),
            'limit' => (int)$limit,
            'offset' => (int)$offset,
            'products' => $paginator->items()
        ];
    }

    public static function getNewArrivalProducts($request, $limit = 10, $offset = 1)
    {
        $user = Helpers::getCustomerInformation($request);
        $products = Product::active()
            ->with(['rating', 'tags', 'seller.shop', 'flashDealProducts.flashDeal', 'clearanceSale' => function ($query) {
                return $query->active();
            }])
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user['id'] : '0');
            }]);

        $products = ProductManager::getPriorityWiseNewArrivalProductsQuery(query: app(OffersInLists::class)->once(products: $products), dataLimit: $limit, offset: $offset);

        $currentDate = date('Y-m-d H:i:s');
        $products?->map(function ($product) use ($currentDate) {
            $flashDealStatus = 0;
            $flashDealEndDate = 0;
            if (count($product->flashDealProducts) > 0) {
                $flashDeal = null;
                foreach ($product->flashDealProducts as $flashDealData) {
                    if ($flashDealData->flashDeal) {
                        $flashDeal = $flashDealData->flashDeal;
                    }
                }
                if ($flashDeal) {
                    $startDate = date('Y-m-d H:i:s', strtotime($flashDeal->start_date));
                    $endDate = date('Y-m-d H:i:s', strtotime($flashDeal->end_date));
                    $flashDealStatus = $flashDeal->status == 1 && (($currentDate >= $startDate) && ($currentDate <= $endDate)) ? 1 : 0;
                    $flashDealEndDate = $flashDeal->end_date;
                }
            }
            $product['flash_deal_status'] = $flashDealStatus;
            $product['flash_deal_end_date'] = $flashDealEndDate;
            return $product;
        });

        return $products;
    }

    public static function getFeaturedProductsList($request, $limit = 10, $offset = 1): array
    {
        $user = Helpers::getCustomerInformation($request);
        $currentDate = date('Y-m-d H:i:s');
        // Change review to ratting
        $products = Product::with(['seller.shop', 'rating', 'tags', 'flashDealProducts.flashDeal', 'clearanceSale' => function ($query) {
            return $query->active();
        }])->active()
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }])
            ->where('featured', 1)
            ->withCount(['orderDetails', 'reviews']);

        $products = self::getPriorityWiseFeaturedProductsQuery(query: app(OffersInLists::class)->once(products: $products), dataLimit: $limit, offset: $request->get('page', $offset), appends: $request->all());

        $products?->map(function ($product) use ($currentDate) {
            $flashDealStatus = 0;
            $flashDealEndDate = 0;
            if (count($product->flashDealProducts) > 0) {
                $flashDeal = null;
                foreach ($product->flashDealProducts as $flashDealData) {
                    if ($flashDealData->flashDeal) {
                        $flashDeal = $flashDealData->flashDeal;
                    }
                }
                if ($flashDeal) {
                    $startDate = date('Y-m-d H:i:s', strtotime($flashDeal->start_date));
                    $endDate = date('Y-m-d H:i:s', strtotime($flashDeal->end_date));
                    $flashDealStatus = $flashDeal->status == 1 && (($currentDate >= $startDate) && ($currentDate <= $endDate)) ? 1 : 0;
                    $flashDealEndDate = $flashDeal->end_date;
                }
            }
            $product['flash_deal_status'] = $flashDealStatus;
            $product['flash_deal_end_date'] = $flashDealEndDate;
            return $product;
        });

        return [
            'total_size' => $products->total(),
            'limit' => (int)$limit,
            'offset' => (int)$offset,
            'products' => $products->items()
        ];
    }

    public static function getTopRatedProducts($request, $limit = 10, $offset = 1)
    {
        $user = Helpers::getCustomerInformation($request);
        $currentDate = date('Y-m-d H:i:s');

        $reviews = Review::select('product_id', DB::raw('AVG(rating) as count'))
            ->groupBy('product_id')->get();
        $getReviewProductIds = [];
        foreach ($reviews as $review) {
            $getReviewProductIds[] = $review['product_id'];
        }

        $productListData = Product::active()->withSum('orderDetails', 'qty', function ($query) {
            $query->where('delivery_status', 'delivered');
        })
            ->with(['seller.shop', 'category', 'reviews', 'rating', 'flashDealProducts.flashDeal',
                'wishList' => function ($query) use ($user) {
                    return $query->where('customer_id', $user != 'offline' ? $user->id : '0');
                },
                'compareList' => function ($query) use ($user) {
                    return $query->where('user_id', $user != 'offline' ? $user->id : '0');
                }, 'clearanceSale' => function ($query) {
                    return $query->active();
                }])
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }]);

        $productListData = ProductManager::getPriorityWiseTopRatedProductsQuery(query: app(OffersInLists::class)->once(products: $productListData->whereIn('id', $getReviewProductIds)), dataLimit: $limit, offset: $offset);

        $productListData?->map(function ($product) use ($currentDate) {
            $flashDealStatus = 0;
            $flashDealEndDate = 0;
            if (count($product->flashDealProducts) > 0) {
                $flashDeal = null;
                foreach ($product->flashDealProducts as $flashDealData) {
                    if ($flashDealData->flashDeal) {
                        $flashDeal = $flashDealData->flashDeal;
                    }
                }
                if ($flashDeal) {
                    $startDate = date('Y-m-d H:i:s', strtotime($flashDeal->start_date));
                    $endDate = date('Y-m-d H:i:s', strtotime($flashDeal->end_date));
                    $flashDealStatus = $flashDeal->status == 1 && (($currentDate >= $startDate) && ($currentDate <= $endDate)) ? 1 : 0;
                    $flashDealEndDate = $flashDeal->end_date;
                }
            }
            $product['flash_deal_status'] = $flashDealStatus;
            $product['flash_deal_end_date'] = $flashDealEndDate;
            $product['reviews_count'] = $product->reviews->count();
            unset($product->reviews);
            return $product;
        });

        return $productListData;
    }

    public static function getBestSellingProductsList($request, $limit = 10, $offset = 1)
    {
        $user = Helpers::getCustomerInformation($request);
        $currentDate = date('Y-m-d H:i:s');

        $orderDetails = OrderDetail::with('product')
            ->select('product_id', DB::raw('COUNT(product_id) as count'))
            ->groupBy('product_id')
            ->get();

        $getOrderedProductIds = [];
        foreach ($orderDetails as $detail) {
            $getOrderedProductIds[] = $detail['product_id'];
        }

        $productListData = Product::active()->withSum('orderDetails', 'qty', function ($query) {
            $query->where('delivery_status', 'delivered');
        })
            ->with(['seller.shop', 'category', 'reviews', 'rating', 'flashDealProducts.flashDeal',
                'wishList' => function ($query) use ($user) {
                    return $query->where('customer_id', $user != 'offline' ? $user->id : '0');
                },
                'compareList' => function ($query) use ($user) {
                    return $query->where('user_id', $user != 'offline' ? $user->id : '0');
                }, 'clearanceSale' => function ($query) {
                    return $query->active();
                }])
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }]);

        $productListData = ProductManager::getPriorityWiseBestSellingProductsQuery(query: app(OffersInLists::class)->once(products: $productListData->whereIn('id', $getOrderedProductIds)), dataLimit: $limit, offset: $offset);

        $productListData?->map(function ($product) use ($currentDate) {
            $flashDealStatus = 0;
            $flashDealEndDate = 0;
            if (count($product->flashDealProducts) > 0) {
                $flashDeal = null;
                foreach ($product->flashDealProducts as $flashDealData) {
                    if ($flashDealData->flashDeal) {
                        $flashDeal = $flashDealData->flashDeal;
                    }
                }
                if ($flashDeal) {
                    $startDate = date('Y-m-d H:i:s', strtotime($flashDeal->start_date));
                    $endDate = date('Y-m-d H:i:s', strtotime($flashDeal->end_date));
                    $flashDealStatus = $flashDeal->status == 1 && (($currentDate >= $startDate) && ($currentDate <= $endDate)) ? 1 : 0;
                    $flashDealEndDate = $flashDeal->end_date;
                }
            }
            $product['flash_deal_status'] = $flashDealStatus;
            $product['flash_deal_end_date'] = $flashDealEndDate;
            $product['reviews_count'] = $product->reviews->count();
            unset($product->reviews);
            return $product;
        });

        return $productListData;
    }

    public static function get_seller_best_selling_products($request, Shop $shop, $limit = 10, $offset = 1)
    {
        $user = Helpers::getCustomerInformation($request);
        $paginator = OrderDetail::with(['product.rating', 'product' => function ($query) use ($user) {
            return $query->withCount(['wishList' => function ($query) use ($user) {
                return $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }]);
        }])
            ->whereHas('product', function ($query) use ($shop) {
                return $query->when($shop['author_type'] == 'admin', function ($query) use ($shop) {
                    return $query->where(['added_by' => 'admin'])->active();
                })
                    ->when($shop['author_type'] != 'admin', function ($query) use ($shop) {
                        return $query->where(['added_by' => 'seller', 'user_id' => $shop['seller_id']])->active();
                    });
            })
            ->select('product_id', DB::raw('COUNT(product_id) as count'))
            ->groupBy('product_id')
            ->orderBy("count", 'desc')
            ->paginate($limit, ['*'], 'page', $offset);

        $data = [];
        foreach ($paginator as $order) {
            $data[] = $order->product;
        }

        return [
            'total_size' => $paginator->total(),
            'limit' => (int)$limit,
            'offset' => (int)$offset,
            'products' => $data
        ];
    }

    public static function get_related_products($product_id, $request = null)
    {
        $user = Helpers::getCustomerInformation($request);
        $product = Product::find($product_id);
        $products = SimilarProducts::of(product: $product)->with(['rating', 'flashDealProducts.flashDeal', 'tags', 'seller.shop', 'clearanceSale' => function ($query) {
            return $query->active();
        }])
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }])
            ->limit(10)
            ->get();

        $currentDate = date('Y-m-d H:i:s');
        $products?->map(function ($product) use ($currentDate) {
            $flashDealStatus = 0;
            $flashDealEndDate = 0;
            if (count($product->flashDealProducts) > 0) {
                $flashDeal = null;
                foreach ($product->flashDealProducts as $flashDealData) {
                    if ($flashDealData->flashDeal) {
                        $flashDeal = $flashDealData->flashDeal;
                    }
                }
                if ($flashDeal) {
                    $startDate = date('Y-m-d H:i:s', strtotime($flashDeal->start_date));
                    $endDate = date('Y-m-d H:i:s', strtotime($flashDeal->end_date));
                    $flashDealStatus = $flashDeal->status == 1 && (($currentDate >= $startDate) && ($currentDate <= $endDate)) ? 1 : 0;
                    $flashDealEndDate = $flashDeal->end_date;
                }
            }
            $product['flash_deal_status'] = $flashDealStatus;
            $product['flash_deal_end_date'] = $flashDealEndDate;
            return $product;
        });

        return $products;
    }

    /**
     * Everything a search finds, best match first: the website, the app and every list that can be searched ask here, so the same words find
     * the same products wherever they are typed.
     *
     * @return list<int>
     */
    public static function normalizedSearchProductIds(?string $searchKey): array
    {
        return $searchKey === null || trim($searchKey) === '' ? [] : app(OffersInLists::class)->withTheirCards(productIds: app(ProductSearchService::class)->found($searchKey));
    }

    /** @return array{total_size:int, limit:int, offset:int, products:array} */
    public static function normalizedSearchProducts($request, ?string $name, $limit = 10, $offset = 1): array
    {
        return self::search_products(request: $request, name: (string) $name, limit: $limit ?: 10, offset: $offset ?: 1);
    }

    /** Narrows a list to what the words find, the best match first: the order is written for the first five hundred, which is further than anybody turns. */
    public static function narrowedToTheFound($query, ?string $words): mixed
    {
        $found = self::normalizedSearchProductIds(searchKey: $words);
        $places = array_map(static fn (int $id, int $place): string => "WHEN $id THEN $place", array_slice($found, 0, 500), array_keys(array_slice($found, 0, 500)));

        return $query->whereIntegerInRaw('products.id', $found)
            ->when($places !== [], fn ($query) => $query->orderByRaw('CASE products.id ' . implode(' ', $places) . ' ELSE ' . count($places) . ' END')->orderBy('products.id'));
    }

    /**
     * Narrows a product query to one category, whether it is a top, a sub or a sub-sub category (B-13).
     *
     * Public because the API's category product list reads the SAME question through `CategoryManager::products()` and used to read it a
     * different way -- a `like` over the `category_ids` JSON text -- so the two lists could disagree about which products are in a category.
     * The project's rule is that web and API logic stay in sync, and the way to keep them in sync is one reader.
     */
    public static function whereInCategory($query, $category)
    {
        return $query->where(function ($categoryQuery) use ($category) {
            $categoryQuery->where(['category_id' => $category])
                ->orWhere(['sub_category_id' => $category])
                ->orWhere(['sub_sub_category_id' => $category]);
        });
    }

    public static function search_products($request, $name, $category = 'all', $limit = 10, $offset = 1): array
    {
        $user = Helpers::getCustomerInformation($request);
        $found = self::normalizedSearchProductIds(searchKey: $name);

        $products = Product::active()
            ->with(['rating', 'tags', 'clearanceSale' => fn ($query) => $query->active()])
            ->whereIntegerInRaw('id', $found)
            ->withCount(['wishList' => fn ($query) => $query->where('customer_id', $user != 'offline' ? $user->id : '0')])
            ->when(isset($category) && $category != 'all', fn ($query) => self::whereInCategory(query: $query, category: $category));
        $products = self::getPriorityWiseSearchedProductQuery(query: app(OffersInLists::class)->once(products: $products), found: $found, dataLimit: $limit, offset: $offset);

        return [
            'total_size' => $products->total(),
            'limit' => (int)$limit,
            'offset' => (int)$offset,
            'products' => $products->items()
        ];
    }

    public static function suggestion_products($name, $limit = 10, $offset = 1)
    {
        $key = [base64_decode($name)];

        $product = Product::select('name')
            ->active()
            ->with(['rating', 'tags'])->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('name', 'like', "%{$value}%")
                        ->orWhereHas('tags', function ($query) use ($key) {
                            $query->where(function ($q) use ($key) {
                                foreach ($key as $value) {
                                    $q->where('tag', 'like', "%{$value}%");
                                }
                            });
                        });
                }
            })->paginate($limit, ['*'], 'page', $offset);


        return [
            'products' => $product->items()
        ];
    }

    public static function getSearchProductsForWeb($name, $category = 'all', $limit = 10, $offset = 1): array
    {
        return self::search_products(request: request(), name: $name, category: $category, limit: $limit, offset: $offset);
    }

    public static function translated_product_search($name, $category = 'all', $limit = 10, $offset = 1): array
    {
        return self::search_products(request: request(), name: base64_decode($name), category: $category, limit: $limit, offset: $offset);
    }

    public static function getTranslatedProductSearchForWeb($name, $category = 'all', $limit = 10, $offset = 1): array
    {
        return self::search_products(request: request(), name: $name, category: $category, limit: $limit, offset: $offset);
    }

    public static function product_image_path($image_type)
    {
        $path = '';
        if ($image_type == 'thumbnail') {
            $path = asset('storage/app/public/product/thumbnail');
        } elseif ($image_type == 'product') {
            $path = asset('storage/app/public/product');
        }
        return $path;
    }

    public static function get_product_review($id)
    {
        return Review::where(['product_id' => $id])->where('status', 1)->get();
    }

    public static function get_rating($reviews)
    {
        $rating5 = 0;
        $rating4 = 0;
        $rating3 = 0;
        $rating2 = 0;
        $rating1 = 0;
        foreach ($reviews as $key => $review) {
            if ($review->rating == 5) {
                $rating5 += 1;
            }
            if ($review->rating == 4) {
                $rating4 += 1;
            }
            if ($review->rating == 3) {
                $rating3 += 1;
            }
            if ($review->rating == 2) {
                $rating2 += 1;
            }
            if ($review->rating == 1) {
                $rating1 += 1;
            }
        }
        return [$rating5, $rating4, $rating3, $rating2, $rating1];
    }

    public static function get_overall_rating($reviews)
    {
        $totalRating = count($reviews);
        $rating = 0;
        foreach ($reviews as $key => $review) {
            $rating += $review->rating;
        }
        if ($totalRating == 0) {
            $overallRating = 0;
        } else {
            $overallRating = number_format($rating / $totalRating, 2);
        }

        return [$overallRating, $totalRating];
    }

    public static function get_shipping_methods($product)
    {
        if ($product['added_by'] == 'seller') {
            $methods = ShippingMethod::where(['creator_id' => $product['user_id']])->where(['status' => 1])->get();
            if ($methods->count() == 0) {
                $methods = ShippingMethod::where(['creator_type' => 'admin'])->where(['status' => 1])->get();
            }
        } else {
            $methods = ShippingMethod::where(['creator_type' => 'admin'])->where(['status' => 1])->get();
        }

        return $methods;
    }

    public static function getProductAuthorsInfo(object|array $product): array
    {
        $productAuthorIds = [];
        $productAuthorNames = [];
        $productAuthors = [];
        if ($product?->digitalProductAuthors && count($product?->digitalProductAuthors) > 0) {
            foreach ($product?->digitalProductAuthors as $author) {
                $productAuthorIds[] = $author['author_id'];
                $productAuthors[] = $author?->author;
                if ($author?->author?->name) {
                    $productAuthorNames[] = $author?->author?->name;
                }
            }
        }
        return [
            'ids' => $productAuthorIds,
            'names' => $productAuthorNames,
            'data' => $productAuthors,
        ];
    }

    public static function getProductPublishingHouseInfo(object|array $product): array
    {
        $productPublishingHouseIds = [];
        $productPublishingHouseNames = [];
        $productPublishingHouses = [];
        if ($product?->digitalProductPublishingHouse && count($product?->digitalProductPublishingHouse) > 0) {
            foreach ($product?->digitalProductPublishingHouse as $publishingHouse) {
                $productPublishingHouseIds[] = $publishingHouse['publishing_house_id'];
                $productPublishingHouses[] = $publishingHouse?->publishingHouse;
                if ($publishingHouse?->publishingHouse?->name) {
                    $productPublishingHouseNames[] = $publishingHouse?->publishingHouse?->name;
                }
            }
        }
        return [
            'ids' => $productPublishingHouseIds,
            'names' => $productPublishingHouseNames,
            'data' => $productPublishingHouses,
        ];
    }

    public static function get_seller_products($slug, $request)
    {
        $limit = PagedList::sizeOrTheShopsDefault(asked: $request['limit'] ?? 10);
        $offset = $request['offset'];
        $user = Helpers::getCustomerInformation($request);
        $shop = Shop::where('slug', $slug)->first();
        if (!$shop) {
            return new LengthAwarePaginator([], 0, $limit);
        }
        $categories = $request->filled('category') ? (json_decode($request->category, true) ?? []) : [];
        $publishingHouses = $request->filled('publishing_houses') ? (json_decode($request->publishing_houses, true) ?? []) : [];
        $productAuthors = $request->filled('product_authors') ? (json_decode($request->product_authors, true) ?? []) : [];

        $categoryList = Category::where(['position' => 0])->whereIn('id', $categories)->pluck('id')->toArray();
        $subCategoryIds = Category::where(['position' => 1])->whereIn('id', $categories)->pluck('id')->toArray();
        $subSubCategoryIds = Category::where(['position' => 2])->whereIn('id', $categories)->pluck('id')->toArray();


        $products = Product::active()
            ->with(['rating', 'flashDealProducts.flashDeal', 'tags', 'digitalProductAuthors.author', 'digitalProductPublishingHouse.publishingHouse', 'clearanceSale' => function ($query) {
                return $query->active();
            }])
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }])
            ->when(in_array($request['product_type'], ['physical', 'digital']), function ($query) use ($request) {
                return $query->where(['product_type' => $request['product_type']]);
            })
            ->when($shop['author_type'] == 'admin', function ($query) {
                return $query->where(['added_by' => 'admin']);
            })
            ->when($shop['author_type'] != 'admin', function ($query) use ($shop) {
                return $query->where(['added_by' => 'seller'])
                    ->where('user_id', $shop['seller_id']);
            })
            ->when($request->search, function ($query) use ($request) {
                $key = explode(' ', $request->search);
                foreach ($key as $value) {
                    $query->where('name', 'like', "%{$value}%");
                }
            })
            ->when($request->has('brand_ids') && json_decode($request->brand_ids), function ($query) use ($request) {
                $query->whereIn('brand_id', json_decode($request->brand_ids));
            })
            ->when($request->has('category') && count($categoryList) > 0, function ($query) use ($categoryList, $subCategoryIds, $subSubCategoryIds) {
                return $query->whereIn('category_id', $categoryList)
                    ->when(count($subCategoryIds) > 0, function ($query) use ($subCategoryIds) {
                        return $query->whereIn('sub_category_id', $subCategoryIds);
                    })->when(count($subSubCategoryIds) > 0, function ($query) use ($subSubCategoryIds) {
                        return $query->whereIn('sub_sub_category_id', $subSubCategoryIds);
                    });
            })
            ->when($request->has('publishing_houses') && $publishingHouses, fn ($query) => BooksInAList::publishedBy(products: $query, houses: (array) $publishingHouses))
            ->when($request->has('product_authors') && $productAuthors, fn ($query) => BooksInAList::writtenBy(products: $query, authors: (array) $productAuthors))
            ->when($request['offer_type'] == 'clearance_sale', function ($query) {
                $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                return $query->whereIn('id', $stockClearanceProductIds);
            })
            ->when($request->has('product_id') && $request['product_id'], function ($query) use ($request) {
                return $query->whereNotIn('id', [$request['product_id']]);
            });

        $products = ProductFilters::narrow(products: $products, request: $request);

        if (request('offer_type') == 'clearance_sale') {
            $products = ProductManager::getPriorityWiseClearanceSaleProductsQuery(query: $products, dataLimit: $request['limit'], offset: $request['offset']);
        } else {
            $products = ProductManager::getPriorityWiseVendorProductListQuery(query: $products);
        }

        $currentDate = date('Y-m-d H:i:s');
        $products?->map(function ($product) use ($currentDate) {
            $product->digital_product_authors_names = self::getProductAuthorsInfo(product: $product)['names'];
            $product->digital_product_publishing_house_names = self::getProductPublishingHouseInfo(product: $product)['names'];

            $flashDealStatus = 0;
            $flashDealEndDate = 0;
            if (count($product->flashDealProducts) > 0) {
                $flashDeal = null;
                foreach ($product->flashDealProducts as $flashDealData) {
                    if ($flashDealData->flashDeal) {
                        $flashDeal = $flashDealData->flashDeal;
                    }
                }
                if ($flashDeal) {
                    $startDate = date('Y-m-d H:i:s', strtotime($flashDeal->start_date));
                    $endDate = date('Y-m-d H:i:s', strtotime($flashDeal->end_date));
                    $flashDealStatus = $flashDeal->status == 1 && (($currentDate >= $startDate) && ($currentDate <= $endDate)) ? 1 : 0;
                    $flashDealEndDate = $flashDeal->end_date;
                }
            }
            $product['flash_deal_status'] = $flashDealStatus;
            $product['flash_deal_end_date'] = $flashDealEndDate;
            return $product;
        });

        $currentPage = $offset ?? Paginator::resolveCurrentPage('page');
        $totalSize = $products->count();
        $results = $products->forPage($currentPage, $limit);
        return new LengthAwarePaginator(items: $results, total: $totalSize, perPage: $limit, currentPage: $currentPage, options: [
            'path' => Paginator::resolveCurrentPath(),
            'appends' => $request->all(),
        ]);
    }

    public static function get_seller_all_products($seller_id, $limit = 10, $offset = 1)
    {
        $paginator = Product::with(['rating', 'tags'])
            ->where(['user_id' => $seller_id, 'added_by' => 'seller'])
            ->orderBy('id', 'desc')
            ->paginate($limit, ['*'], 'page', $offset);

        return [
            'total_size' => $paginator->total(),
            'limit' => (int)$limit,
            'offset' => (int)$offset,
            'products' => $paginator->items()
        ];
    }

    public static function get_discounted_product($request, $limit = 10, $offset = 1)
    {
        $user = Helpers::getCustomerInformation($request);

        $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();

        //change review to ratting
        $products = Product::with(['rating', 'reviews', 'tags', 'clearanceSale' => function ($query) {
            return $query->active();
        }])->active()
            ->withCount(['reviews', 'wishList' => function ($query) use ($user) {
                $query->where('customer_id', $user != 'offline' ? $user->id : '0');
            }])
            ->where(function ($subQuery) use ($stockClearanceProductIds) {
                return $subQuery->where(function ($query) {
                    return $query->where('discount', '!=', 0);
                })->orWhere(function ($query) use ($stockClearanceProductIds) {
                    return $query->whereIn('id', $stockClearanceProductIds);
                });
            });
        $paginator = app(OffersInLists::class)->once(products: $products)->orderBy('id', 'desc')->paginate($limit, ['*'], 'page', $offset);

        return [
            'total_size' => $paginator->total(),
            'limit' => (int)$limit,
            'offset' => (int)$offset,
            'products' => $paginator->items()
        ];
    }

    public static function export_product_reviews($data)
    {
        $storage = [];
        foreach ($data as $item) {
            $storage[] = [
                'product' => $item->product['name'] ?? '',
                'customer' => isset($item->customer) ? $item->customer->f_name . ' ' . $item->customer->l_name : '',
                'comment' => $item->comment,
                'rating' => $item->rating
            ];
        }
        return $storage;
    }

    public static function get_user_total_product($added_by, $user_id)
    {
        $total_product = Product::active()->where(['added_by' => $added_by, 'user_id' => $user_id])->count();
        return $total_product;
    }

    public static function get_products_rating_quantity($products)
    {
        $rating5 = 0;
        $rating4 = 0;
        $rating3 = 0;
        $rating2 = 0;
        $rating1 = 0;

        foreach ($products as $product) {
            $review = Review::where(['product_id' => $product])->avg('rating');
            if ($review == 5) {
                $rating5 += 1;
            } else if ($review >= 4 && $review < 5) {
                $rating4 += 1;
            } else if ($review >= 3 && $review < 4) {
                $rating3 += 1;
            } else if ($review >= 2 && $review < 3) {
                $rating2 += 1;
            } else if ($review >= 1 && $review < 2) {
                $rating1 += 1;
            }
        }

        return [$rating5, $rating4, $rating3, $rating2, $rating1];
    }

    public static function get_products_delivery_charge($product, $quantity)
    {
        $delivery_cost = 0;
        $shipping_model = getWebConfig(name: 'shipping_method');
        $shipping_type = "";

        if ($shipping_model == "inhouse_shipping") {
            $shipping_type = ShippingType::where(['seller_id' => 0])->first();
            if ($shipping_type->shipping_type == "category_wise") {
                $cat_id = $product->category_id;
                $CategoryShippingCost = CategoryShippingCost::where(['seller_id' => 0, 'category_id' => $cat_id])->forStorefront()->first();
                $delivery_cost = $CategoryShippingCost ?
                    ($CategoryShippingCost->multiply_qty != 0 ? ($CategoryShippingCost->cost * $quantity) : $CategoryShippingCost->cost)
                    : 0;

            } elseif ($shipping_type->shipping_type == "product_wise") {
                $delivery_cost = $product->multiply_qty != 0 ? ($product->shipping_cost * $quantity) : $product->shipping_cost;
            } elseif ($shipping_type->shipping_type == 'order_wise') {
                $max_order_wise_shipping_cost = ShippingMethod::where(['creator_id' => 1, 'creator_type' => 'admin', 'status' => 1])->max('cost');
                $min_order_wise_shipping_cost = ShippingMethod::where(['creator_id' => 1, 'creator_type' => 'admin', 'status' => 1])->min('cost');
            }
        } elseif ($shipping_model == "sellerwise_shipping") {

            if ($product->added_by == "admin") {
                $shipping_type = ShippingType::where('seller_id', '=', 0)->first();
            } else {
                $shipping_type = ShippingType::where('seller_id', '!=', 0)->where(['seller_id' => $product->user_id])->first();
            }

            if ($shipping_type) {
                $shipping_type = $shipping_type ?? ShippingType::where('seller_id', '=', 0)->first();
                if ($shipping_type->shipping_type == "category_wise") {
                    $cat_id = $product->category_id;
                    if ($product->added_by == "admin") {
                        $CategoryShippingCost = CategoryShippingCost::where(['seller_id' => 0, 'category_id' => $cat_id])->forStorefront()->first();
                    } else {
                        $CategoryShippingCost = CategoryShippingCost::where(['seller_id' => $product->user_id, 'category_id' => $cat_id])->forStorefront()->first();
                    }

                    $delivery_cost = $CategoryShippingCost ?
                        ($CategoryShippingCost->multiply_qty != 0 ? ($CategoryShippingCost->cost * $quantity) : $CategoryShippingCost->cost)
                        : 0;
                } elseif ($shipping_type->shipping_type == "product_wise") {
                    $delivery_cost = $product->multiply_qty != 0 ? ($product->shipping_cost * $quantity) : $product->shipping_cost;
                } elseif ($shipping_type->shipping_type == 'order_wise') {
                    $max_order_wise_shipping_cost = ShippingMethod::where(['creator_id' => $product->user_id, 'creator_type' => $product->added_by, 'status' => 1])->max('cost');
                    $min_order_wise_shipping_cost = ShippingMethod::where(['creator_id' => $product->user_id, 'creator_type' => $product->added_by, 'status' => 1])->min('cost');
                }
            }
        }
        $data = [
            'delivery_cost' => $delivery_cost,
            'delivery_cost_max' => isset($max_order_wise_shipping_cost) ? $max_order_wise_shipping_cost : 0,
            'delivery_cost_min' => isset($min_order_wise_shipping_cost) ? $min_order_wise_shipping_cost : 0,
            'shipping_type' => $shipping_type->shipping_type ?? '',
        ];
        return $data;
    }

    public static function getProductsColorsArray($productIds = []): array
    {
        $colorsMerge = [];
        $colorsCollection = Product::active()->where('colors', '!=', '[]')
            ->when(!empty($productIds), function ($query) use ($productIds) {
                return $query->whereIn('id', $productIds);
            })
            ->pluck('colors')->unique()->toArray();
        foreach ($colorsCollection as $colorJson) {
            $colorArray = json_decode($colorJson, true);
            if ($colorArray) {
                $colorsMerge = array_merge($colorsMerge, $colorArray);
            }
        }
        return array_unique($colorsMerge);
    }

    /**
     * What a list is put in order by. Where only a page of it is shown, no more is read of each product than the order goes by.
     *
     * @param  list<string>  $needed  the relations among it
     */
    private static function readToSort(Builder $query, int|string|null $dataLimit, array $needed = []): Collection
    {
        if ($dataLimit === 'all') {
            return $query->get();
        }

        return self::ofFewColumns(query: $query, columns: ['id', 'name', 'product_type', 'current_stock', 'added_by', 'user_id'], needed: $needed)->get();
    }

    /**
     * The same list, read by these columns of a product and what is counted of it.
     *
     * @param  list<string>  $columns
     * @param  list<string>  $needed
     */
    private static function ofFewColumns(Builder $query, array $columns, array $needed = []): Builder
    {
        $few = (clone $query)->withoutGlobalScope('translate')->setEagerLoads(array_intersect_key($query->getEagerLoads(), array_flip($needed)));
        $few->getQuery()->columns = [
            ...array_map(static fn (string $column): string => 'products.' . $column, $columns),
            ...array_filter($few->getQuery()->columns ?? [], static fn ($column): bool => !in_array($column, ['*', 'products.*'], true)),
        ];

        return $few;
    }

    /** A page of a list that was put in order: the products it shows are read whole, and stand where they stood. */
    private static function pageOfTheSorted(Builder $query, Collection $sorted, int|string|null $dataLimit, int|string|null $offset, ?array $appends): LengthAwarePaginator
    {
        $dataLimit = PagedList::sizeOrTheShopsDefault(asked: $dataLimit);
        $currentPage = $offset ?? Paginator::resolveCurrentPage('page');
        $shown = $sorted->forPage($currentPage, $dataLimit);
        $whole = $shown->isEmpty() ? collect() : $query->whereIntegerInRaw('products.id', $shown->pluck('id'))->get()->keyBy('id');

        return new LengthAwarePaginator(items: $shown->map(static fn ($product) => $whole->get($product->id))->filter(), total: $sorted->count(), perPage: $dataLimit, currentPage: $currentPage, options: [
            'path' => Paginator::resolveCurrentPath(),
            'appends' => $appends,
        ]);
    }

    public static function getPriorityWiseFeaturedProductsQuery($query, $dataLimit = 'all', $offset = 1, $appends = null)
    {
        $featuredProductSortBy = getWebConfig(name: 'featured_product_priority');

        $query = $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating');

        if ($featuredProductSortBy && ($featuredProductSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $featuredProductSortBy['temporary_close_sorting']);

            if ($featuredProductSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            if ($featuredProductSortBy['sort_by'] == 'latest_created') {
                $query = $query->orderBy('id', 'desc');
            } elseif ($featuredProductSortBy['sort_by'] == 'first_created') {
                $query = $query->orderBy('id', 'asc');
            } elseif ($featuredProductSortBy['sort_by'] == 'most_order') {
                $query = $query->orderBy('order_details_count', 'desc');
            } elseif ($featuredProductSortBy['sort_by'] == 'reviews_count') {
                $query = $query->orderBy('reviews_count', 'desc');
            } elseif ($featuredProductSortBy['sort_by'] == 'rating') {
                $query = $query->orderBy('reviews_avg_rating', 'desc')->orderBy('reviews_avg_rating', 'desc');
            } elseif ($featuredProductSortBy['sort_by'] == 'a_to_z') {
                $query = $query->orderBy('name', 'asc');
            } elseif ($featuredProductSortBy['sort_by'] == 'z_to_a') {
                $query = $query->orderBy('name', 'desc');
            }

            $whole = $query->where(['featured' => 1]);
            $query = self::readToSort(query: $whole, dataLimit: $dataLimit);

            if ($featuredProductSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }

            if ($featuredProductSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }

            if ($dataLimit != 'all') {
                return self::pageOfTheSorted(query: $whole, sorted: $query, dataLimit: $dataLimit, offset: $offset, appends: $appends);
            }

            return $query;
        }

        $query = $query->where(['featured' => 1])->orderBy('id', 'desc');

        if ($dataLimit != 'all') {
            return $query->paginate(PagedList::sizeOrTheShopsDefault(asked: $dataLimit), ['*'], 'page', request()->get('page', $offset));
        }

        return $query->orderBy('id', 'desc')->get();
    }


    public static function getPriorityWiseTopRatedProductsQuery($query, $dataLimit = 'all', $offset = 1, $appends = null)
    {
        $topRatedProductSortBy = getWebConfig(name: 'top_rated_product_list_priority');

        $query = $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating');

        if ($topRatedProductSortBy && ($topRatedProductSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $topRatedProductSortBy['temporary_close_sorting']);

            if ($topRatedProductSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            if ($topRatedProductSortBy['sort_by'] == 'latest_created') {
                $query = $query->orderBy('id', 'desc');
            } elseif ($topRatedProductSortBy['sort_by'] == 'first_created') {
                $query = $query->orderBy('id', 'asc');
            } elseif ($topRatedProductSortBy['sort_by'] == 'most_order') {
                $query = $query->orderBy('order_details_count', 'desc');
            } elseif ($topRatedProductSortBy['sort_by'] == 'reviews_count') {
                $query = $query->orderBy('reviews_count', 'desc');
            } elseif ($topRatedProductSortBy['sort_by'] == 'rating') {
                $query = $query->orderBy('reviews_avg_rating', 'desc')->orderBy('reviews_avg_rating', 'desc');
            } elseif ($topRatedProductSortBy['sort_by'] == 'a_to_z') {
                $query = $query->orderBy('name', 'asc');
            } elseif ($topRatedProductSortBy['sort_by'] == 'z_to_a') {
                $query = $query->orderBy('name', 'desc');
            }

            $whole = $query;
            $query = self::readToSort(query: $whole, dataLimit: $dataLimit);

            if ($topRatedProductSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }

            if ($topRatedProductSortBy['minimum_rating_point'] == '4') {
                $query = $query->filter(function ($shop) {
                    return $shop->reviews_avg_rating >= 4;
                });
            } else if ($topRatedProductSortBy['minimum_rating_point'] == '3.5') {
                $query = $query->filter(function ($shop) {
                    return $shop->reviews_avg_rating >= 3.5;
                });
            } else if ($topRatedProductSortBy['minimum_rating_point'] == '3') {
                $query = $query->filter(function ($shop) {
                    return $shop->reviews_avg_rating >= 3;
                });
            } else if ($topRatedProductSortBy['minimum_rating_point'] == '2') {
                $query = $query->filter(function ($shop) {
                    return $shop->reviews_avg_rating >= 2;
                });
            }

            if ($topRatedProductSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }

            if ($dataLimit != 'all') {
                return self::pageOfTheSorted(query: $whole, sorted: $query, dataLimit: $dataLimit, offset: $offset, appends: $appends);
            }

            return $query;
        }

        $query = $query->orderBy('reviews_count', 'desc');

        if ($dataLimit != 'all') {
            return $query->paginate(PagedList::sizeOrTheShopsDefault(asked: $dataLimit), ['*'], 'page', request()->get('page', $offset));
        }

        return $query->get();
    }

    public static function getPriorityWiseBestSellingProductsQuery($query, $dataLimit = 'all', $offset = 1, $appends = null)
    {
        $bestSellingProductSortBy = getWebConfig(name: 'best_selling_product_list_priority');

        $query = $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating');

        if ($bestSellingProductSortBy && ($bestSellingProductSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $bestSellingProductSortBy['temporary_close_sorting']);

            if ($bestSellingProductSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            if ($bestSellingProductSortBy['sort_by'] == 'latest_created') {
                $query = $query->orderBy('id', 'desc');
            } elseif ($bestSellingProductSortBy['sort_by'] == 'first_created') {
                $query = $query->orderBy('id', 'asc');
            } elseif ($bestSellingProductSortBy['sort_by'] == 'most_order') {
                $query = $query->orderBy('order_details_count', 'desc');
            } elseif ($bestSellingProductSortBy['sort_by'] == 'reviews_count') {
                $query = $query->orderBy('reviews_count', 'desc');
            } elseif ($bestSellingProductSortBy['sort_by'] == 'rating') {
                $query = $query->orderBy('reviews_avg_rating', 'desc')->orderBy('reviews_avg_rating', 'desc');
            } elseif ($bestSellingProductSortBy['sort_by'] == 'a_to_z') {
                $query = $query->orderBy('name', 'asc');
            } elseif ($bestSellingProductSortBy['sort_by'] == 'z_to_a') {
                $query = $query->orderBy('name', 'desc');
            }

            $whole = $query;
            $query = self::readToSort(query: $whole, dataLimit: $dataLimit);

            if ($bestSellingProductSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }

            if ($bestSellingProductSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }

            if ($dataLimit != 'all') {
                return self::pageOfTheSorted(query: $whole, sorted: $query, dataLimit: $dataLimit, offset: $offset, appends: $appends);
            }

            return $query;
        }

        $query = $query->orderBy('order_details_count', 'desc');

        if ($dataLimit != 'all') {
            return $query->paginate(PagedList::sizeOrTheShopsDefault(asked: $dataLimit), ['*'], 'page', request()->get('page', $offset));
        }

        return $query->get();
    }

    public static function getPriorityWiseNewArrivalProductsQuery($query, $dataLimit = 'all', $offset = 1, $appends = null)
    {
        $newArrivalProductSortBy = getWebConfig(name: 'new_arrival_product_list_priority');

        $query = $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating');

        if ($newArrivalProductSortBy && ($newArrivalProductSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $newArrivalProductSortBy['temporary_close_sorting']);

            if ($newArrivalProductSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            if ($newArrivalProductSortBy['duration'] && $newArrivalProductSortBy['duration'] != 0) {
                $currentDate = Carbon::now();
                $query = $query->when($newArrivalProductSortBy['duration_type'] == 'days', function ($query) use ($currentDate, $newArrivalProductSortBy) {
                    $getDate = $currentDate->subDays($newArrivalProductSortBy['duration'] ?? 60);
                    return $query->whereDate('created_at', '>=', $getDate);
                })->when($newArrivalProductSortBy['duration_type'] == 'month', function ($query) use ($currentDate, $newArrivalProductSortBy) {
                    $getMonth = $currentDate->subMonths($newArrivalProductSortBy['duration'] ?? 1);
                    return $query->whereDate('created_at', '>=', $getMonth);
                });
            }

            if ($newArrivalProductSortBy['sort_by'] == 'latest_created') {
                $query = $query->orderBy('id', 'desc');
            } elseif ($newArrivalProductSortBy['sort_by'] == 'first_created') {
                $query = $query->orderBy('id', 'asc');
            } elseif ($newArrivalProductSortBy['sort_by'] == 'most_order') {
                $query = $query->orderBy('order_details_count', 'desc');
            } elseif ($newArrivalProductSortBy['sort_by'] == 'reviews_count') {
                $query = $query->orderBy('reviews_count', 'desc');
            } elseif ($newArrivalProductSortBy['sort_by'] == 'rating') {
                $query = $query->orderBy('reviews_avg_rating', 'desc')->orderBy('reviews_avg_rating', 'desc');
            } elseif ($newArrivalProductSortBy['sort_by'] == 'a_to_z') {
                $query = $query->orderBy('name', 'asc');
            } elseif ($newArrivalProductSortBy['sort_by'] == 'z_to_a') {
                $query = $query->orderBy('name', 'desc');
            }

            $whole = $query;
            $query = self::readToSort(query: $whole, dataLimit: $dataLimit);

            if ($newArrivalProductSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }

            if ($newArrivalProductSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }

            if ($dataLimit != 'all') {
                return self::pageOfTheSorted(query: $whole, sorted: $query, dataLimit: $dataLimit, offset: $offset, appends: $appends);
            }

            return $query;
        }

        $query = $query->orderBy('id', 'desc');

        if ($dataLimit != 'all') {
            return $query->paginate(PagedList::sizeOrTheShopsDefault(asked: $dataLimit), ['*'], 'page', request()->get('page', $offset));
        }

        return $query->get();
    }

    /** The products of a category in the order the shop has set, as far as the database can put them in order. */
    public static function inTheOrderOfACategory(Builder $query): Builder
    {
        $categoryWiseProductSortBy = getWebConfig(name: 'category_wise_product_list_priority');

        $query = $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating');

        if ($categoryWiseProductSortBy && ($categoryWiseProductSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $categoryWiseProductSortBy['temporary_close_sorting']);

            if ($categoryWiseProductSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            if ($categoryWiseProductSortBy['sort_by'] == 'latest_created') {
                $query = $query->orderBy('id', 'desc');
            } elseif ($categoryWiseProductSortBy['sort_by'] == 'first_created') {
                $query = $query->orderBy('id', 'asc');
            } elseif ($categoryWiseProductSortBy['sort_by'] == 'most_order') {
                $query = $query->orderBy('order_details_count', 'desc');
            } elseif ($categoryWiseProductSortBy['sort_by'] == 'reviews_count') {
                $query = $query->orderBy('reviews_count', 'desc');
            } elseif ($categoryWiseProductSortBy['sort_by'] == 'rating') {
                $query = $query->orderBy('reviews_avg_rating', 'desc')->orderBy('reviews_avg_rating', 'desc');
            } elseif ($categoryWiseProductSortBy['sort_by'] == 'a_to_z') {
                $query = $query->orderBy('name', 'asc');
            } elseif ($categoryWiseProductSortBy['sort_by'] == 'z_to_a') {
                $query = $query->orderBy('name', 'desc');
            }

            return $query;
        }

        return $query->orderBy('order_details_count', 'desc');
    }

    /**
     * The products each of these categories begins with, in its order.
     *
     * @param  iterable<int, int>  $categoryIds
     * @return array<int, list<int>>
     */
    public static function firstOfEachCategory(iterable $categoryIds, int $many): array
    {
        $all = self::inTheOrderOfACategory(query: app(OffersInLists::class)->once(products: Product::active()->whereIn('category_id', $categoryIds)))->orderBy('products.id');

        return self::ofFewColumns(query: $all, columns: ['id', 'category_id'])->toBase()->get()->groupBy('category_id')
            ->map(static fn ($products): array => $products->take($many)->pluck('id')->all())->all();
    }

    public static function getPriorityWiseCategoryWiseProductsQuery($query, $dataLimit = 'all', $offset = 1, $appends = null)
    {
        $categoryWiseProductSortBy = getWebConfig(name: 'category_wise_product_list_priority');

        $query = self::inTheOrderOfACategory(query: $query);

        if ($categoryWiseProductSortBy && ($categoryWiseProductSortBy['custom_sorting_status'] == 1)) {
            $whole = $query;
            $query = self::readToSort(query: $whole, dataLimit: $dataLimit);

            if ($categoryWiseProductSortBy['temporary_close_sorting'] == 'hide') {
                $inHouseShopInTemporaryClose = Cache::get(IN_HOUSE_SHOP_TEMPORARY_CLOSE_STATUS) ?? 0;
                if ($inHouseShopInTemporaryClose) {
                    $query = $query->filter(function ($product) {
                        return $product->added_by != 'admin';
                    });
                }
            }

            if ($categoryWiseProductSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->filter(function ($product) {
                    return $product->product_type != 'digital' && $product->current_stock > 0;
                });
            }

            if ($categoryWiseProductSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }

            if ($categoryWiseProductSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }

            if ($dataLimit != 'all') {
                return self::pageOfTheSorted(query: $whole, sorted: $query, dataLimit: $dataLimit, offset: $offset, appends: $appends);
            }

            return $query;
        }

        if ($dataLimit != 'all') {
            return $query->paginate(PagedList::sizeOrTheShopsDefault(asked: $dataLimit), ['*'], 'page', request()->get('page', $offset));
        }

        return $query->get();
    }

    public static function getPriorityWiseFeatureDealQuery($query, $dataLimit = 'all', $offset = 1, $appends = null)
    {
        $featureDealSortBy = getWebConfig(name: 'feature_deal_priority');

        $query = $query->with([
            'seller.shop',
            'flashDealProducts.featureDeal',
            'flashDealProducts.featureDeal' => function ($query) {
                return $query->whereDate('start_date', '<=', DayOfTheMarket::today())
                    ->whereDate('end_date', '>=', DayOfTheMarket::today());
            }
        ])
            ->whereHas('flashDealProducts.featureDeal', function ($query) {
                $query->whereDate('start_date', '<=', DayOfTheMarket::today())
                    ->whereDate('end_date', '>=', DayOfTheMarket::today());
            })->withCount(['orderDetails', 'reviews', 'wishList'])
            ->withAvg('reviews', 'rating');

        if ($featureDealSortBy && ($featureDealSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $featureDealSortBy['temporary_close_sorting'] ?? null);

            if ($featureDealSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            $whole = $query;
            $query = self::readToSort(query: $whole, dataLimit: $dataLimit);

            if ($featureDealSortBy['sort_by'] == 'latest_created') {
                $query = $query->sortByDesc('id');
            } elseif ($featureDealSortBy['sort_by'] == 'first_created') {
                $query = $query->sortBy('id');
            } elseif ($featureDealSortBy['sort_by'] == 'most_order') {
                $query = $query->sortByDesc('order_details_count');
            } elseif ($featureDealSortBy['sort_by'] == 'reviews_count') {
                $query = $query->sortByDesc('reviews_count');
            } elseif ($featureDealSortBy['sort_by'] == 'rating') {
                $query = $query->sortByDesc('reviews_avg_rating')->sortByDesc('reviews_avg_rating');
            } elseif ($featureDealSortBy['sort_by'] == 'a_to_z') {
                $query = $query->sortBy(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            } elseif ($featureDealSortBy['sort_by'] == 'z_to_a') {
                $query = $query->sortByDesc(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            }

            if ($featureDealSortBy['out_of_stock_product'] == 'desc') {
                $stockProduct = $query->filter(function ($product) {
                    return $product->product_type == 'digital' || $product->current_stock != 0;
                });
                $outOfStock = $query->filter(function ($product) {
                    return $product->current_stock <= 0 && $product->product_type != 'digital';
                });
                $query = $stockProduct->merge($outOfStock);
            }

            if (isset($featureDealSortBy['temporary_close_sorting']) && $featureDealSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }

            if ($dataLimit != 'all') {
                return self::pageOfTheSorted(query: $whole, sorted: $query, dataLimit: $dataLimit, offset: $offset, appends: $appends);
            }

            if ($query) {
                foreach ($query as $product) {
                    $flashDealStatus = 0;
                    $flashDealEndDate = 0;
                    foreach ($product->flashDealProducts as $deal) {
                        $flashDealStatus = $deal->flashDeal ? 1 : $flashDealStatus;
                        $flashDealEndDate = isset($deal->flashDeal->end_date) ? date('Y-m-d H:i:s', strtotime($deal->flashDeal->end_date)) : $flashDealEndDate;
                    }
                    $product['flash_deal_status'] = $flashDealStatus;
                    $product['flash_deal_end_date'] = $flashDealEndDate;
                }
            }

            return $query;
        }

        if ($dataLimit != 'all') {
            return $query->paginate(PagedList::sizeOrTheShopsDefault(asked: $dataLimit), ['*'], 'page', request()->get('page', $offset));
        }

        return $query->orderBy('id', 'desc')->get();
    }

    /**
     * The list a search answers with: in the order the query was given, or else in that of $found, the best match first, or by name where nothing was
     * searched for; and then as the shop has set what comes last or not at all.
     *
     * @param  list<int>  $found
     */
    public static function getPriorityWiseSearchedProductQuery($query, array $found, $dataLimit = 'all', $offset = 1, $appends = null): Collection|LengthAwarePaginator
    {
        $searchedProductListSortBy = getWebConfig(name: 'searched_product_list_priority');
        $isSetByTheShop = $searchedProductListSortBy && $searchedProductListSortBy['custom_sorting_status'] == 1;

        if ($isSetByTheShop) {
            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $searchedProductListSortBy['temporary_close_sorting']);
            if ($searchedProductListSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }
        }

        $soldOutLast = $isSetByTheShop && $searchedProductListSortBy['out_of_stock_product'] == 'desc';
        $closedLast = $isSetByTheShop && $searchedProductListSortBy['temporary_close_sorting'] == 'desc';
        if ($found === [] && $query->getQuery()->orders === null) {
            $query = $query->orderBy('name');
        }
        $hasAnOrder = $query->getQuery()->orders !== null;
        $places = array_flip($found);
        $inOrder = static function ($products) use ($hasAnOrder, $places, $soldOutLast, $closedLast) {
            $products = $hasAnOrder ? $products : $products->sortBy(static fn ($product): int => $places[$product->id] ?? PHP_INT_MAX);
            $products = $soldOutLast ? self::mergeStockAndOutOfStockProduct(query: $products) : $products;

            return $closedLast ? $products->sortBy(self::isOfAClosedShop()) : $products;
        };
        $whole = static fn ($query) => $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating')->get();

        if ($dataLimit === 'all') {
            return $inOrder($whole($query));
        }

        // The page is cut from all that was found, and only its own products are read whole.
        $all = $inOrder((clone $query)->withoutGlobalScope('translate')->withoutEagerLoads()->select(['products.id', 'product_type', 'current_stock', 'added_by', 'user_id'])->get());
        $page = PagedList::pageCountedFromOne($offset ?? Paginator::resolveCurrentPage('page'));
        $dataLimit = PagedList::sizeOrTheShopsDefault(asked: $dataLimit);
        $ids = $all->forPage($page, $dataLimit)->pluck('id')->all();
        $shown = $ids === [] ? collect() : $whole($query->whereIn('products.id', $ids))->sortBy(static fn ($product): int => array_search($product->id, $ids, true));

        return new LengthAwarePaginator(items: $shown->values(), total: $all->count(), perPage: $dataLimit, currentPage: $page, options: [
            'path' => Paginator::resolveCurrentPath(),
            'appends' => $appends,
        ]);
    }

    public static function getPriorityWiseFlashDealsProductsQuery($id = null, $userId = null, $dataLimit = 10): array
    {
        $flashDeal = self::flashDealOfToday(id: $id);
        $flashDealProducts = $flashDeal ? self::productsOfTheFlashDeal(flashDeal: $flashDeal, userId: $userId) : null;

        return [
            'flashDeal' => $flashDeal,
            'flashDealProducts' => $dataLimit === 'all' ? $flashDealProducts : $flashDealProducts?->take($dataLimit),
        ];
    }

    public static function flashDealOfToday(int|string|null $id = null): ?FlashDeal
    {
        $cacheKey = storefrontCacheKey(key: 'cache_flash_deal_' . ($id ?? 'default'));
        $cacheKeys = Cache::get(CACHE_FLASH_DEAL_KEYS, []);

        if (!in_array($cacheKey, $cacheKeys)) {
            $cacheKeys[] = $cacheKey;
            Cache::put(CACHE_FLASH_DEAL_KEYS, $cacheKeys, CACHE_FOR_3_HOURS);
        }

        return rememberInTheLanguageRead(key: $cacheKey, keptFor: CACHE_FOR_3_HOURS, read: function () use ($id) {
            return FlashDeal::where(['deal_type' => 'flash_deal', 'status' => 1])
                ->when($id, function ($query) use ($id) {
                    return $query->where(['id' => $id]);
                })
                ->whereDate('start_date', '<=', DayOfTheMarket::today())
                ->whereDate('end_date', '>=', DayOfTheMarket::today())
                ->with('seo')
                ->withCount('activeProducts as products_count')
                ->first();
        });
    }

    public static function productsOfTheFlashDeal(FlashDeal $flashDeal, int|string|null $userId = null): Collection
    {
        return self::getPriorityWiseFlashDealsProductsQuerySorting(
            query: Product::active()->with(['compareList', 'clearanceSale' => function ($query) {
                return $query->active();
            }]),
            flashDeal: $flashDeal,
            userId: $userId,
        );
    }

    /** Whether a customer would find anything behind the way to the flash deal. */
    public static function hasProductsInTheFlashDeal(FlashDeal $flashDeal): bool
    {
        $priority = getWebConfig(name: 'flash_deal_priority');
        $isSoldOutHidden = is_array($priority) && $priority['custom_sorting_status'] == 1 && $priority['out_of_stock_product'] == 'hide';

        return Product::active()->flashDeal($flashDeal['id'])
            ->when($isSoldOutHidden, static fn ($query) => $query->where(static fn ($query) => $query->where('product_type', 'digital')->orWhere('current_stock', '>', 0)))
            ->exists();
    }

    public static function getPriorityWiseFlashDealsProductsQuerySorting($query, $flashDeal, $userId = null)
    {
        $flashDealSortBy = getWebConfig(name: 'flash_deal_priority');

        $query = $query->flashDeal($flashDeal['id'])
            ->with(['seller.shop', 'rating', 'reviews'])
            ->withCount(['orderDetails', 'reviews'])
            ->withAvg('reviews', 'rating');

        if ($flashDealSortBy && ($flashDealSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $flashDealSortBy['temporary_close_sorting'] ?? 'desc');

            if ($flashDealSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            $query = $query->get();

            if ($flashDealSortBy['sort_by'] == 'latest_created') {
                $query = $query->sortByDesc('id');
            } elseif ($flashDealSortBy['sort_by'] == 'first_created') {
                $query = $query->sortBy('id');
            } elseif ($flashDealSortBy['sort_by'] == 'most_order') {
                $query = $query->sortByDesc('order_details_count');
            } elseif ($flashDealSortBy['sort_by'] == 'reviews_count') {
                $query = $query->sortByDesc('reviews_count');
            } elseif ($flashDealSortBy['sort_by'] == 'rating') {
                $query = $query->sortByDesc('reviews_avg_rating');
            } elseif ($flashDealSortBy['sort_by'] == 'a_to_z') {
                $query = $query->sortBy(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            } elseif ($flashDealSortBy['sort_by'] == 'z_to_a') {
                $query = $query->sortByDesc(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            }

            if ($flashDealSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }

            if (isset($flashDealSortBy['temporary_close_sorting']) && $flashDealSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }
            return $query;
        }

        return $query->get();
    }

    public static function getPriorityWiseTopVendorQuery($query)
    {
        $request = Request::capture();
        $topVendorsSortBy = getWebConfig(name: 'top_vendor_list_priority');

        if ($topVendorsSortBy && ($topVendorsSortBy['custom_sorting_status'] == 1)) {
            if ($topVendorsSortBy['minimum_rating_point'] == '4') {
                $query = $query->filter(function ($shop) {
                    return $shop->average_rating >= 4;
                });
            } else if ($topVendorsSortBy['minimum_rating_point'] == '3.5') {
                $query = $query->filter(function ($shop) {
                    return $shop->average_rating >= 3.5;
                });
            } else if ($topVendorsSortBy['minimum_rating_point'] == '3') {
                $query = $query->filter(function ($shop) {
                    return $shop->average_rating >= 3;
                });
            } else if ($topVendorsSortBy['minimum_rating_point'] == '2') {
                $query = $query->filter(function ($shop) {
                    return $shop->average_rating >= 2;
                });
            }

            if ($topVendorsSortBy['vacation_mode_sorting'] == 'hide') {
                $query = $query->filter(function ($shop) {
                    return $shop->is_vacation_mode_now != 1;
                });
            }

            if ($topVendorsSortBy['temporary_close_sorting'] == 'hide') {
                $query = $query->filter(function ($shop) {
                    return $shop->temporary_close != 1;
                });
            }

            if ($topVendorsSortBy['sort_by'] == 'order') {
                $query = $query->sortByDesc('orders_count');
            } elseif ($topVendorsSortBy['sort_by'] == 'reviews_count') {
                $query = $query->sortByDesc('review_count');
            } elseif ($topVendorsSortBy['sort_by'] == 'rating') {
                $query = $query->sortByDesc('average_rating');
            } elseif ($topVendorsSortBy['sort_by'] == 'rating_and_review') {
                $query = $query->sortByDesc('review_count')->sortByDesc('average_rating');
            }

            if ($topVendorsSortBy['vacation_mode_sorting'] == 'desc') {
                $query = $query->sortBy('is_vacation_mode_now');
            }

            if ($topVendorsSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy('temporary_close');
            }
            return $query;
        }
        return $query;
    }

    public static function getPriorityWiseVendorQuery($query)
    {
        $vendorsSortBy = getWebConfig(name: 'vendor_list_priority');
        $nameOfTheShop = static fn (Seller|Shop $vendor): ?string => $vendor instanceof Seller ? $vendor->shop?->name : $vendor->name;

        if ($vendorsSortBy && ($vendorsSortBy['custom_sorting_status'] == 1)) {

            if ($vendorsSortBy['sort_by'] == 'most_order') {
                $query = $query->sortByDesc('orders_count');
            } elseif ($vendorsSortBy['sort_by'] == 'reviews_count') {
                $query = $query->sortByDesc('review_count');
            } elseif ($vendorsSortBy['sort_by'] == 'rating') {
                $query = $query->sortByDesc('average_rating');
            } elseif ($vendorsSortBy['sort_by'] == 'latest_created') {
                $query = $query->sortByDesc('id');
            } elseif ($vendorsSortBy['sort_by'] == 'first_created') {
                $query = $query->sortBy('id');
            } elseif ($vendorsSortBy['sort_by'] == 'a_to_z') {
                $query = $query->sortBy($nameOfTheShop, SORT_NATURAL | SORT_FLAG_CASE);
            } elseif ($vendorsSortBy['sort_by'] == 'z_to_a') {
                $query = $query->sortByDesc($nameOfTheShop, SORT_NATURAL | SORT_FLAG_CASE);
            }

            if ($vendorsSortBy['vacation_mode_sorting'] == 'hide') {
                $query = $query->filter(function ($shop) {
                    return $shop->is_vacation_mode_now != 1;
                });
            } elseif ($vendorsSortBy['vacation_mode_sorting'] == 'desc') {
                $query = $query->sortBy('is_vacation_mode_now');
            }

            if ($vendorsSortBy['temporary_close_sorting'] == 'hide') {
                $query = $query->filter(function ($shop) {
                    return $shop->temporary_close != 1;
                });
            } elseif ($vendorsSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy('temporary_close');
            }

            return $query;
        }
        return $query;
    }

    public static function getPriorityWiseVendorProductListQuery($query)
    {
        $vendorProductListSortBy = getWebConfig(name: 'vendor_product_list_priority');
        $query = $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating');

        if ($vendorProductListSortBy && ($vendorProductListSortBy['custom_sorting_status'] == 1)) {
            if ($vendorProductListSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            $query = $query->get();

            if ($vendorProductListSortBy['sort_by'] == 'latest_created') {
                $query = $query->sortByDesc('id');
            } elseif ($vendorProductListSortBy['sort_by'] == 'first_created') {
                $query = $query->sortBy('id');
            } elseif ($vendorProductListSortBy['sort_by'] == 'most_order') {
                $query = $query->sortByDesc('order_details_count');
            } elseif ($vendorProductListSortBy['sort_by'] == 'reviews_count') {
                $query = $query->sortByDesc('reviews_count');
            } elseif ($vendorProductListSortBy['sort_by'] == 'rating') {
                $query = $query->sortByDesc('reviews_avg_rating');
            } elseif ($vendorProductListSortBy['sort_by'] == 'a_to_z') {
                $query = $query->sortBy(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            } elseif ($vendorProductListSortBy['sort_by'] == 'z_to_a') {
                $query = $query->sortByDesc(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            }

            if ($vendorProductListSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }
            return $query;
        }

        return $query->orderBy('id', 'desc')->get();
    }

    public static function applySellerFilters($query, $request)
    {
        return $query
            ->when($request->brand_id, fn($query) => $query->where('brand_id', $request->brand_id))
            ->when($request->category_id, fn($query) => $query->where('category_id', $request->category_id))
            ->when($request->sub_category_id, fn($query) => $query->where('sub_category_id', $request->sub_category_id))
            ->when($request->sub_sub_category_id, fn($query) => $query->where('sub_sub_category_id', $request->sub_sub_category_id))
            ->when($request->product_type, fn($query) => $query->where('product_type', $request->product_type))
            ->when($request->publishing_house_id, function ($query) use ($request) {
                $query->whereHas('digitalProductPublishingHouse', fn($subQuery) => $subQuery->where('publishing_house_id', $request->publishing_house_id)
                );
            })
            ->when($request->author_id, function ($query) use ($request) {
                $query->whereHas('digitalProductAuthors', fn($subQuery) => $subQuery->where('author_id', $request->author_id)
                );
            });
    }

    public static function getSortingProductByTemporaryClose($query, $temporaryCloseStatus)
    {
        return $query->when($temporaryCloseStatus == 'hide', function ($query) use ($temporaryCloseStatus) {
            return $query->where(function ($query) use ($temporaryCloseStatus) {
                return $query->where(['added_by' => 'seller'])->whereHas('seller.shop', function ($query) {
                    return $query->where(['temporary_close' => 0]);
                })->orWhere(function ($query) use ($temporaryCloseStatus) {
                    $inHouseShopInTemporaryClose = Cache::get(IN_HOUSE_SHOP_TEMPORARY_CLOSE_STATUS);
                    if (!$inHouseShopInTemporaryClose && $temporaryCloseStatus == 'hide') {
                        return $query->where(['added_by' => 'admin']);
                    } else {
                        return $query;
                    }
                });
            });
        });
    }

    /** A list read by few columns has not read the names a customer sees; one that goes by them reads them all at once. */
    private static function byTheirNames(Collection $products): Closure|string
    {
        if ($products->isEmpty() || $products->first()->relationLoaded('translations')) {
            return 'name';
        }
        $names = Translation::where(['translationable_type' => Product::class, 'locale' => RequestArea::languageOfTheReader(), 'key' => 'name'])
            ->whereIntegerInRaw('translationable_id', $products->pluck('id'))->toBase()->pluck('value', 'translationable_id');

        return static fn (Product $product): ?string => $names[$product->id] ?? $product->getRawOriginal('name');
    }

    /** @return Closure(Product): int whether the shop of a product is closed for now, asked once for a whole list */
    private static function isOfAClosedShop(): Closure
    {
        $ownShop = (int) (Cache::get(IN_HOUSE_SHOP_TEMPORARY_CLOSE_STATUS) ?? 0);
        $closed = array_flip(Shop::where('temporary_close', 1)->pluck('seller_id')->all());

        return static fn ($product): int => match ($product->added_by) {
            'admin' => $ownShop,
            'seller' => (int) isset($closed[$product->user_id]),
            default => 0,
        };
    }

    public static function mergeStockAndOutOfStockProduct($query): mixed
    {
        $stockProduct = $query->filter(function ($product) {
            return $product->product_type == 'digital' || $product->current_stock > 0;
        });
        $outOfStock = $query->filter(function ($product) {
            return $product->current_stock <= 0 && $product->product_type != 'digital';
        });
        return $stockProduct->merge($outOfStock);
    }

    /** @param array<int, int|string>|null $productIds the products whose names are asked for, or null for those of the whole platform; none asked for is none answered */
    public static function getPublishingHouseList(?array $productIds = null, $vendorId = null, $type = null): mixed
    {
        $publishingHouseList = PublishingHouse::with(['publishingHouseProducts'])
            ->withCount(['publishingHouseProducts' => function ($query) use ($productIds, $vendorId, $type) {
                return $query->whereHas('product', function ($query) use ($productIds, $vendorId, $type) {
                    return $query->active()->where('product_type', 'digital')->when($productIds !== null, function ($query) use ($productIds) {
                        return $query->whereIn('id', $productIds);
                    })->when($vendorId && $vendorId == 0, function ($query) use ($vendorId) {
                        return $query->where(['added_by' => 'admin']);
                    })->when($vendorId && $vendorId != 0, function ($query) use ($vendorId) {
                        return $query->where(['user_id' => $vendorId, 'added_by' => 'seller']);
                    })->when(request('offer_type') == 'clearance_sale' || request()->segment(1) == 'clearance-sale-products', function ($query) use ($type) {
                        return $query->when($type != 'count', function ($query) {
                            $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                            return $query->whereIn('id', $stockClearanceProductIds);
                        });
                    })->when(request('offer_type') == 'flash-deals' || FacadesRequest::is('flash-deals/*'), function ($query) use ($type) {
                        return $query->when($type != 'count', function ($query) {
                            return $query->whereHas('flashDealProducts.flashDeal');
                        });
                    });
                });
            }])->when($productIds !== null, function ($query) use ($productIds, $vendorId) {
                return $query->whereHas('publishingHouseProducts.product', function ($query) use ($productIds, $vendorId) {
                    return $query->active()->where('product_type', 'digital')->when($productIds !== null, function ($query) use ($productIds, $vendorId) {
                        return $query->whereIn('id', $productIds);
                    })->when($vendorId && $vendorId == 0, function ($query) use ($vendorId) {
                        return $query->where(['added_by' => 'admin']);
                    })->when($vendorId && $vendorId != 0, function ($query) use ($vendorId) {
                        return $query->where(['user_id' => $vendorId, 'added_by' => 'seller']);
                    });
                });
            })
            ->get()->sortByDesc('publishing_house_products_count');

        $productIdsArray = [];
        foreach ($publishingHouseList as $publishingHouseGroup) {
            if ($publishingHouseGroup?->publishingHouseProducts) {
                foreach ($publishingHouseGroup->publishingHouseProducts as $publishingHouse) {
                    $productIdsArray[] = $publishingHouse->product_id;
                }
            }
        }

        if (request()->is('flash-deals*')) {
            $productIdsArray = self::getFlashDealProductsArray();
        }
        $productCount = Product::active()
            ->where(['product_type' => 'digital'])
            ->whereNotIn('id', $productIdsArray)
            ->when($productIds !== null, function ($query) use ($productIds) {
                return $query->whereIn('id', $productIds);
            })
            ->when($vendorId && $vendorId == 0, function ($query) use ($vendorId) {
                return $query->where(['added_by' => 'admin']);
            })->when($vendorId && $vendorId != 0, function ($query) use ($vendorId) {
                return $query->where(['user_id' => $vendorId, 'added_by' => 'seller']);
            })
            ->when(request('offer_type') == 'clearance_sale' || request()->segment(1) == 'clearance-sale-products', function ($query) use ($vendorId, $type) {
                return $query->when($type != 'count', function ($query) {
                    $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                    return $query->whereIn('id', $stockClearanceProductIds);
                });
            })
            ->when(request('offer_type') == 'flash-deals' || FacadesRequest::is('flash-deals/*'), function ($query) use ($type) {
                return $query->when($type != 'count', function ($query) {
                    return $query->whereHas('flashDealProducts.flashDeal');
                });
            })
            ->count();
        if ($productCount > 0) {
            $unknownItem = new PublishingHouse([
                "name" => "Unknown",
                "created_at" => now(),
                "updated_at" => now(),
            ]);
            $unknownItem['id'] = 0;
            $unknownItem['publishing_house_products_count'] = $productCount;
            return $publishingHouseList->push($unknownItem);
        }
        return $publishingHouseList;
    }

    /** @param array<int, int|string>|null $productIds the products whose names are asked for, or null for those of the whole platform; none asked for is none answered */
    public static function getProductAuthorList(?array $productIds = null, $vendorId = null): mixed
    {
        $authorList = Author::withCount(['digitalProductAuthor' => function ($query) use ($productIds, $vendorId) {
            return $query->whereHas('product', function ($query) use ($productIds, $vendorId) {
                return $query->active()->where('product_type', 'digital')->when($productIds !== null, function ($query) use ($productIds, $vendorId) {
                    return $query->whereIn('id', $productIds);
                })
                    ->when($vendorId && $vendorId == 0, function ($query) use ($vendorId) {
                        return $query->where(['added_by' => 'admin']);
                    })->when($vendorId && $vendorId != 0, function ($query) use ($vendorId) {
                        return $query->where(['user_id' => $vendorId, 'added_by' => 'seller']);
                    })
                    ->when(request('offer_type') == 'clearance_sale' || request()->segment(1) == 'clearance-sale-products', function ($query) {
                        $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                        return $query->whereIn('id', $stockClearanceProductIds);
                    })
                    ->when(request('offer_type') == 'flash-deals' || FacadesRequest::is('flash-deals/*'), function ($query) {
                        return $query->whereHas('flashDealProducts.flashDeal');
                    });
            });
        }])->when($productIds !== null, function ($query) use ($productIds, $vendorId) {
            return $query->whereHas('digitalProductAuthor.product', function ($query) use ($productIds, $vendorId) {
                return $query->active()->where('product_type', 'digital')->when($productIds !== null, function ($query) use ($productIds) {
                    return $query->whereIn('id', $productIds);
                })
                    ->when($vendorId && $vendorId == 0, function ($query) use ($vendorId) {
                        return $query->where(['added_by' => 'admin']);
                    })->when($vendorId && $vendorId != 0, function ($query) use ($vendorId) {
                        return $query->where(['user_id' => $vendorId, 'added_by' => 'seller']);
                    });
            });
        })->orderBy('name', 'asc')->get()->sortByDesc('digital_product_author_count');

        $productIdsArray = [];
        foreach ($authorList as $authorGroup) {
            if ($authorGroup?->digitalProductAuthor) {
                foreach ($authorGroup->digitalProductAuthor as $authorItem) {
                    $productIdsArray[] = $authorItem->product_id;
                }
            }
        }

        if (request()->is('flash-deals*')) {
            $productIdsArray = self::getFlashDealProductsArray();
        }

        $productCount = Product::active()
            ->where(['product_type' => 'digital'])
            ->whereNotIn('id', $productIdsArray)
            ->when($productIds !== null, function ($query) use ($productIds) {
                return $query->whereIn('id', $productIds);
            })
            ->when($vendorId && $vendorId == 0, function ($query) use ($vendorId) {
                return $query->where(['added_by' => 'admin']);
            })->when($vendorId && $vendorId != 0, function ($query) use ($vendorId) {
                return $query->where(['user_id' => $vendorId, 'added_by' => 'seller']);
            })->when(request('offer_type') == 'clearance_sale' || request()->segment(1) == 'clearance-sale-products', function ($query) use ($vendorId) {
                $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                return $query->whereIn('id', $stockClearanceProductIds);
            })
            ->when(request('offer_type') == 'flash-deals' || FacadesRequest::is('flash-deals/*'), function ($query) {
                return $query->whereHas('flashDealProducts.flashDeal');
            })
            ->count();
        if ($productCount > 0) {
            $unknownItem = new Author([
                "name" => "Unknown",
                "created_at" => now(),
                "updated_at" => now(),
            ]);
            $unknownItem['id'] = 0;
            $unknownItem['digital_product_author_count'] = $productCount;
            return $authorList->push($unknownItem);
        }
        return $authorList;
    }

    public static function getFlashDealProductsArray()
    {
        $flashDealQuery = FlashDeal::where(['deal_type' => 'flash_deal', 'status' => 1])
            ->whereDate('start_date', '<=', DayOfTheMarket::today())
            ->whereDate('end_date', '>=', DayOfTheMarket::today())
            ->first();

        $productIdsArray = [];
        if ($flashDealQuery) {
            $flashDealProducts = FlashDealProduct::where(['flash_deal_id' => $flashDealQuery->id])
                ->with('product')
                ->whereHas('product', function ($query) {
                    return $query->active();
                })
                ->get()
                ->pluck('product');

            $productIdsArray = $flashDealProducts?->whereNotNull('id')?->pluck('id')->toArray() ?? [];
        }
        return $productIdsArray;
    }

    public static function getProductListData($request, $productUserID = null, $productAddedBy = null, $type = null): mixed
    {
        $found = self::foundForTheList(request: $request);
        $products = self::eachCardOnce(products: self::productsOfTheList(request: $request, productUserID: $productUserID, productAddedBy: $productAddedBy, type: $type, found: $found), request: $request, isOfOneShop: $productAddedBy !== null, type: $type);

        return self::inTheOrderAskedFor(products: self::asItsCardReadsThem(products: $products), request: $request, productUserID: $productUserID, productAddedBy: $productAddedBy, found: $found);
    }

    /** One page of the same list: all of it is put in its order by the few columns an order goes by, and only the products of the page are read whole. */
    public static function getProductListPage($request, int|string|null $perPage = null, $productUserID = null, $productAddedBy = null, $type = null): LengthAwarePaginator
    {
        $found = self::foundForTheList(request: $request);
        $products = self::eachCardOnce(products: self::productsOfTheList(request: $request, productUserID: $productUserID, productAddedBy: $productAddedBy, type: $type, found: $found), request: $request, isOfOneShop: $productAddedBy !== null, type: $type);
        $goesByPrice = in_array($request->get('sort_by'), ['low-high', 'high-low'], true) || $request['offer_type'] == 'clearance_sale';
        $goesByStars = in_array($request->get('sort_by'), ['rating-low-high', 'rating-high-low'], true) || $request['rating'] != null;

        $all = self::inTheOrderAskedFor(
            products: $products->withoutGlobalScope('translate')->select(self::WHAT_AN_ORDER_GOES_BY)
                ->when($goesByPrice, fn ($query) => $query->with(['clearanceSale' => fn ($query) => $query->active()->with(['setup'])]))
                ->when($goesByStars, fn ($query) => $query->withCount(['reviews' => fn ($query) => $query->active()])->withAvg('reviews', 'rating')),
            request: $request, productUserID: $productUserID, productAddedBy: $productAddedBy, found: $found,
        );
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = PagedList::sizeOrTheShopsDefault(asked: $perPage);
        $places = array_flip($all->forPage($page, $perPage)->pluck('id')->all());
        app(CardsAtAGlance::class)->expect(productIds: array_keys($places));
        $shown = self::asItsCardReadsThem(products: Product::active()->whereIn('products.id', array_keys($places)))
            ->withCount(['orderDetails', 'wishList'])->get()->sortBy(fn ($product): int => $places[$product->id])->values();

        return new LengthAwarePaginator(items: $shown, total: $all->count(), perPage: $perPage, currentPage: $page, options: ['path' => LengthAwarePaginator::resolveCurrentPath()]);
    }

    /** The shelf of one shop shows all that shop sells, and what somebody put into a deal by hand stays in it. */
    private static function eachCardOnce(Builder $products, $request, bool $isOfOneShop, ?string $type): Builder
    {
        $isPickedByHand = $type !== null || FacadesRequest::is('flash-deals/*') || in_array($request['offer_type'], ['clearance_sale', 'featured_deal', 'flash-deals'], true);

        return $isOfOneShop || $isPickedByHand ? $products : app(OffersInLists::class)->once(products: $products);
    }

    /** The products a list is about before a customer narrowed it, which is what its filters are offered from. */
    public static function productsOfTheList($request, $productUserID = null, $productAddedBy = null, $type = null, ?array $found = null): Builder
    {
        $found ??= self::foundForTheList(request: $request);
        if (FacadesRequest::is('flash-deals/*') && $request->has('flash_deals_id') && $request['flash_deals_id']) {
            $type = 'flash-deals';
        }

        $products = Product::active()
            ->when($productAddedBy == 'admin', function ($query) use ($productAddedBy) {
                return $query->where(['added_by' => $productAddedBy]);
            })
            ->when($productUserID && $productAddedBy == 'seller', function ($query) use ($productUserID, $productAddedBy) {
                return $query->where(['added_by' => $productAddedBy, 'user_id' => $productUserID]);
            })
            ->when(in_array($request['product_type'], ['physical', 'digital']), function ($query) use ($request) {
                return $query->where(['product_type' => $request['product_type']]);
            })
            ->when($type == 'flash-deals' && $request->has('flash_deals_id') && !empty($request['flash_deals_id']), function ($query) use ($request) {
                $flashDealProducts = FlashDealProduct::where(['flash_deal_id' => $request['flash_deals_id']])?->pluck('product_id')?->toArray() ?? [];
                return $query->whereIn('id', $flashDealProducts);
            })
            ->when($request['data_from'] == 'brand' && $request['brand_id'], function ($query) use ($request) {
                return $query->where('brand_id', $request['brand_id']);
            })
            ->when($request->has('brand_ids') && !empty($request['brand_ids']) && is_array($request['brand_ids']), function ($query) use ($request) {
                return $query->whereIn('brand_id', $request['brand_ids']);
            })
            ->when($request->has('search_category_value') && !empty($request['search_category_value']) && $request['search_category_value'] != 'all', function ($query) use ($request) {
                return self::whereInCategory(query: $query, category: $request['search_category_value']);
            })
            ->when($request['offer_type'] == 'clearance_sale', function ($query) {
                $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                return $query->whereIn('id', $stockClearanceProductIds);
            })
            ->when($request['offer_type'] == 'clearance_sale' && $productUserID && $productAddedBy == 'seller', function ($query) use ($productUserID, $productAddedBy) {
                $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                return $query->where(['added_by' => $productAddedBy, 'user_id' => $productUserID])->whereIn('id', $stockClearanceProductIds);
            })
            ->when(
                ($request['data_from'] == 'category' && ($request['category_id'] || $request['sub_category_id'] || $request['sub_sub_category_id'])) ||
                ($request->has('category_ids') && !empty($request['category_ids']) && is_array($request['category_ids'])),
                function ($query) use ($request, $productAddedBy, $productUserID) {
                    return self::addAdditionalQueryForCategoryWithSubCategories(
                        request: $request,
                        query: $query,
                        productAddedBy: $productAddedBy,
                        productUserID: $productUserID,
                    );
                })
            ->when($request->has('publishing_house_id') && $request['publishing_house_id'] != '', fn ($query) => BooksInAList::publishedBy(products: $query, houses: [$request['publishing_house_id']]))
            ->when($request->has('publishing_house_ids') && !empty($request['publishing_house_ids']), fn ($query) => BooksInAList::publishedBy(products: $query, houses: (array) $request['publishing_house_ids']))
            ->when($request->has('author_id') && $request['author_id'] != '', fn ($query) => BooksInAList::writtenBy(products: $query, authors: [$request['author_id']]))
            ->when($request->has('author_ids') && !empty($request['author_ids']) && is_array($request['author_ids']), fn ($query) => BooksInAList::writtenBy(products: $query, authors: $request['author_ids']))
            ->when($request['offer_type'] == 'discounted', ProductFilters::onOffer(...))
            ->when($request['data_from'] == 'most-favorite', fn ($query) => $query->whereIn('id', Wishlist::query()->whereNotNull('product_id')->select('product_id')))
            ->when(($request['data_from'] == 'latest' || $request['data_from'] == ''), function ($query) {
                return $query->orderBy('id', 'desc');
            })
            ->when($request['data_from'] == 'top-rated', fn ($query) => $query->whereIn('id', Review::query()->whereNotNull('product_id')->select('product_id')))
            ->when($request['data_from'] == 'best-selling', fn ($query) => $query->whereIn('id', OrderDetail::query()->whereNotNull('product_id')->select('product_id')))
            ->when($request['offer_type'] == 'featured_deal', function ($query) use ($request) {
                $featuredDealID = FlashDeal::where(['deal_type' => 'feature_deal', 'status' => 1])->whereDate('start_date', '<=', DayOfTheMarket::today())
                    ->whereDate('end_date', '>=', DayOfTheMarket::today())->pluck('id')->first();
                $featuredDealProductIDs = $featuredDealID ? FlashDealProduct::where('flash_deal_id', $featuredDealID)->pluck('product_id')->toArray() : [];
                return $query->whereIn('id', $featuredDealProductIDs);
            })
            ->when($found !== null, fn ($query) => $query->whereIntegerInRaw('id', $found))
            ->when(RatingFilter::starsAskedFor($request['ratings'] ?? null) !== null, function ($query) use ($request) {
                $stars = RatingFilter::starsAskedFor($request['ratings']);
                return $query->whereIn('products.id', RatingFilter::productsRated(stars: $stars));
            });

        $products = ProductFilters::narrow(products: $products, request: $request);
        $minPrice = PriceFilter::askedFor($request['min_price'] ?? null);
        $maxPrice = PriceFilter::askedFor($request['max_price'] ?? null);

        return PriceAfterDiscount::between(
            products: $products,
            from: ($minPrice ?? 0) > 0 ? Convert::usdPaymentModule($minPrice, session('currency_code')) : null,
            to: $maxPrice === null ? null : Convert::usdPaymentModule($maxPrice, session('currency_code')),
        );
    }

    /** What the card of a product reads of it. */
    private static function asItsCardReadsThem(Builder $products): Builder
    {
        return $products
            ->with(['category', 'reviews' => function ($query) {
                $query->active();
            }, 'rating', 'seller.shop', 'clearanceSale' => function ($query) {
                return $query->active()->with(['setup']);
            }])
            ->withAvg('reviews', 'rating')
            ->withCount(['reviews' => function ($query) {
                $query->active();
            }])
            ->withSum('orderDetails', 'qty');
    }

    private static function inTheOrderAskedFor(Builder $products, $request, $productUserID, $productAddedBy, ?array $found): Collection
    {
        $productSortBy = $request->get('sort_by');
        $productListData = $products;
        if ($request['data_from'] == 'category') {
            $productListData = ProductManager::getPriorityWiseCategoryWiseProductsQuery(query: $productListData, dataLimit: 'all');
        } elseif ($request['data_from'] == 'top-rated') {
            $productListData = ProductManager::getPriorityWiseTopRatedProductsQuery(query: $productListData);
        } elseif ($request['data_from'] == 'best-selling') {
            $productListData = ProductManager::getPriorityWiseBestSellingProductsQuery(query: $productListData, dataLimit: 'all');
        } elseif ($request['data_from'] == 'featured') {
            $productListData = ProductManager::getPriorityWiseFeaturedProductsQuery(query: $productListData);
        } elseif ($request['offer_type'] == 'featured_deal') {
            $productListData = ProductManager::getPriorityWiseFeatureDealQuery(query: $productListData, dataLimit: 'all');
        } elseif ($request['data_from'] == 'search') {
            $productListData = ProductManager::getPriorityWiseSearchedProductQuery(query: $productListData, found: $found ?? []);
        } elseif ($request['offer_type'] == 'clearance_sale') {
            $productListData = ProductManager::getPriorityWiseClearanceSaleProductsQuery(query: $productListData, dataLimit: 'all');
        } elseif ($productUserID && $productAddedBy) {
            $productListData = ProductManager::getPriorityWiseVendorProductListQuery(query: $productListData);
        } else {
            $productListData = $productListData->get();
        }
        if ($found !== null && $request['data_from'] != 'search' && !$productSortBy) {
            $places = array_flip($found);
            $productListData = $productListData->sortBy(fn ($product): int => $places[$product->id] ?? PHP_INT_MAX);
        }
        if ($productSortBy) {
            if ($request['offer_type'] == 'clearance_sale' && $productSortBy == 'latest') {
                $productListData = $productListData->filter(function ($product) {
                    return isset($product->clearanceSale);
                });
            }
            if ($productSortBy == 'latest') {
                $productListData = $productListData->sortByDesc('id');
            } elseif ($productSortBy == 'low-high') {
                $productListData = $productListData->sortBy(PriceAfterDiscount::of(...));
            } elseif ($productSortBy == 'high-low') {
                $productListData = $productListData->sortByDesc(PriceAfterDiscount::of(...));
            } elseif ($productSortBy == 'a-z') {
                $productListData = $productListData->sortBy(self::byTheirNames(products: $productListData), SORT_NATURAL | SORT_FLAG_CASE);
            } elseif ($productSortBy == 'z-a') {
                $productListData = $productListData->sortByDesc(self::byTheirNames(products: $productListData), SORT_NATURAL | SORT_FLAG_CASE);
            } elseif ($productSortBy == 'rating-low-high') {
                $productListData = $productListData->sortBy('reviews_count')->sortBy('reviews_avg_rating');
            } elseif ($productSortBy == 'rating-high-low') {
                $productListData = $productListData->sortByDesc('reviews_count')->sortByDesc('reviews_avg_rating');
            }
        }

        if ($request['rating'] != null) {
            $productListData = $productListData->map(function ($product) use ($request) {
                $product->rating = floor($product->reviews_avg_rating ?? 0);
                return $product;
            });

            $productListData = $productListData->filter(function ($product) use ($request) {
                return in_array($product->rating, $request['rating']);
            });
        }

        return $productListData;
    }

    /** @return array<int, int>|null the numbers of the products the words of the list find, the nearest first; null where it asks for no words */
    private static function foundForTheList($request): ?array
    {
        if ($request->has('category_ids')) {
            $request->merge(['category_ids' => array_filter((array) $request['category_ids'], fn ($value) => !is_null($value) && $value != 'all')]);
        }
        if ($request->has('search_category_value') && !$request->has('category_ids')) {
            unset($request['search_category_value']);
        }
        $searchKey = self::wordsTheListIsSearchedFor(request: $request);

        return $searchKey === null ? null : self::normalizedSearchProductIds(searchKey: $searchKey);
    }

    /** A list is searched where it says so, where a name stands in its address, or where nothing but words does. */
    private static function wordsTheListIsSearchedFor($request): ?string
    {
        $words = match (true) {
            in_array($request['data_from'], [null, '', 'search'], true) && !empty($request['search']) => $request['search'],
            !empty($request['product_name']) => $request['search'] ?: $request['product_name'],
            !empty($request['name']) => $request['search'] ?: $request['name'],
            default => null,
        };

        return is_string($words) ? $words : null;
    }

    /** Every product of a shop by the few columns its departments, its brands and its figures are gathered from. */
    public static function getAllProductsData($request, $productUserID = null, $productAddedBy = null): mixed
    {
        return Product::active()->withoutGlobalScope('translate')->select(['products.id', 'category_ids', 'brand_id'])
            ->when($productAddedBy == 'admin', function ($query) use ($productAddedBy) {
                return $query->where(['added_by' => $productAddedBy]);
            })
            ->when($request['offer_type'] == 'clearance_sale', function ($query) use ($productAddedBy) {
                $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                return $query->whereIn('id', $stockClearanceProductIds);
            })
            ->when($request['offer_type'] == 'clearance_sale' && $productUserID && $productAddedBy == 'seller', function ($query) use ($productUserID, $productAddedBy) {
                $stockClearanceProductIds = StockClearanceProduct::active()->pluck('product_id')->toArray();
                return $query->where(['added_by' => $productAddedBy, 'user_id' => $productUserID])->whereIn('id', $stockClearanceProductIds);
            })
            ->when($productUserID && $productAddedBy == 'seller', function ($query) use ($productUserID, $productAddedBy) {
                return $query->where(['added_by' => $productAddedBy, 'user_id' => $productUserID]);
            })->get();
    }

    public static function getPriorityWiseClearanceSaleProductsQuery($query, $dataLimit = 'all', $offset = 1, $appends = null)
    {
        $stockClearanceProductSortBy = getWebConfig(name: 'stock_clearance_product_list_priority');
        $stockClearanceVendors = getWebConfig(name: 'stock_clearance_vendor_priority');

        $query = $query->withCount(['orderDetails', 'reviews', 'wishList'])->withAvg('reviews', 'rating');
        if ($stockClearanceProductSortBy && ($stockClearanceProductSortBy['custom_sorting_status'] == 1)) {

            $query = self::getSortingProductByTemporaryClose(query: $query, temporaryCloseStatus: $stockClearanceProductSortBy['temporary_close_sorting']);

            if ($stockClearanceProductSortBy['out_of_stock_product'] == 'hide') {
                $query = $query->where(function ($query) {
                    $query->where('product_type', 'digital')->orWhere(function ($query) {
                        $query->where('product_type', 'physical')->where('current_stock', '>', 0);
                    });
                });
            }

            if ($stockClearanceProductSortBy['sort_by'] == 'clearance_expiration_date') {
                $query = $query->whereHas('clearanceSale.setup', function ($query) {
                    $query->where('duration_end_date', '>=', now());
                });
            }

            $whole = $query;
            $query = self::readToSort(query: $whole, dataLimit: $dataLimit, needed: ['clearanceSale']);

            if ($stockClearanceProductSortBy['sort_by'] == 'latest_created') {
                $query = $query->sortByDesc('id');
            } elseif ($stockClearanceProductSortBy['sort_by'] == 'most_order') {
                $query = $query->sortByDesc('order_details_count');
            } elseif ($stockClearanceProductSortBy['sort_by'] == 'reviews_count') {
                $query = $query->sortByDesc('reviews_count');
            } elseif ($stockClearanceProductSortBy['sort_by'] == 'rating') {
                $query = $query->sortByDesc('reviews_avg_rating');
            } elseif ($stockClearanceProductSortBy['sort_by'] == 'a_to_z') {
                $query = $query->sortBy(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            } elseif ($stockClearanceProductSortBy['sort_by'] == 'z_to_a') {
                $query = $query->sortByDesc(self::byTheirNames(products: $query), SORT_NATURAL | SORT_FLAG_CASE);
            }

            if ($stockClearanceProductSortBy['sort_by'] == 'clearance_expiration_date') {
                $query = $query->sortBy(function ($query) {
                    return $query?->clearanceSale?->setup?->duration_end_date ?? $query?->clearance_sale?->setup?->duration_end_date;
                });
            }

            if (!empty($stockClearanceVendors)) {
                $query = $query->sortBy(function ($query) use ($stockClearanceVendors) {
                    return TheLastPieces::placeInTheLine(shopId: $query?->clearanceSale?->shop_id, line: $stockClearanceVendors);
                });
            }

            if ($stockClearanceProductSortBy['out_of_stock_product'] == 'desc') {
                $query = self::mergeStockAndOutOfStockProduct(query: $query);
            }

            if ($stockClearanceProductSortBy['temporary_close_sorting'] == 'desc') {
                $query = $query->sortBy(self::isOfAClosedShop());
            }

            if ($dataLimit != 'all') {
                return self::pageOfTheSorted(query: $whole, sorted: $query, dataLimit: $dataLimit, offset: $offset, appends: $appends);
            }

            return $query;
        }

        if ($dataLimit != 'all') {
            return $query->paginate(PagedList::sizeOrTheShopsDefault(asked: $dataLimit), ['*'], 'page', request()->get('page', $offset));
        }

        return $query->get();
    }

    public static function updateProductPriceInCartList(object|array $request): void
    {
        $user = Helpers::getCustomerInformation($request);

        $cartItemsList = Cart::with(['product.digitalVariation'])->whereHas('product', function ($query) {
            return $query->active();
        })->when($user == 'offline', function ($query) use ($request) {
            return $query->where(['customer_id' => session('guest_id') ?? app(GuestIdentifier::class)->idNamedByTheCaller($request->guest_id), 'is_guest' => 1]);
        })->when($user != 'offline', function ($query) use ($user) {
            return $query->where(['customer_id' => $user->id, 'is_guest' => '0']);
        })->get();

        foreach ($cartItemsList as $cartItem) {
            $cartItemProduct = $cartItem?->product;

            $priceOfThePayment = PaymentSettlementScope::current()?->prices->priceOfLine(line: (int) $cartItem['id']);
            if ($priceOfThePayment !== null) {
                Cart::where(['id' => $cartItem['id']])->update(['price' => $priceOfThePayment]);
                continue;
            }

            if (empty($cartItem->variant)) {
                $productTax = Helpers::tax_calculation(product: $cartItemProduct, price: $cartItemProduct->unit_price, tax: $cartItemProduct['tax'], tax_type: $cartItemProduct['tax_type']);
                if ($cartItem->tax != $productTax) {
                    Cart::where(['id' => $cartItem['id']])->update(['tax' => $productTax]);
                }
            } else if (!empty($cartItem->variant) && $cartItem->product_type == 'physical') {
                $productVariation = json_decode($cartItemProduct?->variation ?? '', true);
                if (!empty($productVariation)) {
                    foreach ($productVariation as $variation) {
                        if (isset($variation['price'])) {
                            $productTax = Helpers::tax_calculation(product: $cartItemProduct, price: $variation['price'], tax: $cartItemProduct['tax'], tax_type: $cartItemProduct['tax_type']);
                            if (isset($variation['type']) && $variation['type'] == $cartItem->variant && $productTax != $cartItem['tax']) {
                                Cart::where(['id' => $cartItem['id']])->update(['tax' => $productTax]);
                            }
                        }
                    }
                }
            } else if ($cartItem->product_type == 'digital') {
                if (!empty($cartItem->variant) && $cartItemProduct?->digitalVariation && !empty($cartItemProduct?->digitalVariation)) {
                    foreach ($cartItemProduct->digitalVariation as $variation) {
                        $productTax = Helpers::tax_calculation(product: $cartItemProduct, price: $cartItemProduct->unit_price, tax: $cartItemProduct['tax'], tax_type: $cartItemProduct['tax_type']);
                        if ($cartItem->variant == $variation['variant_key'] && $variation['tax'] != $cartItem['tax']) {
                            Cart::where(['id' => $cartItem['id']])->update(['tax' => $productTax]);
                        }
                    }
                }
            }

            if (empty($cartItem->variant) && $cartItem->price != $cartItemProduct->unit_price) {
                Cart::where(['id' => $cartItem['id']])->update(['price' => $cartItemProduct->unit_price]);
            } else if (!empty($cartItem->variant) && $cartItem->product_type == 'physical') {
                $productVariation = json_decode($cartItemProduct?->variation ?? '', true);
                if (!empty($productVariation)) {
                    foreach ($productVariation as $variation) {
                        if (isset($variation['type']) && isset($variation['price']) && $variation['type'] == $cartItem->variant && $variation['price'] != $cartItem['price']) {
                            Cart::where(['id' => $cartItem['id']])->update(['price' => $variation['price']]);
                        }
                    }
                }
            } else if ($cartItem->product_type == 'digital') {
                if (!empty($cartItem->variant) && $cartItemProduct?->digitalVariation && !empty($cartItemProduct?->digitalVariation)) {
                    foreach ($cartItemProduct->digitalVariation as $variation) {
                        if ($cartItem->variant == $variation['variant_key'] && $variation['price'] != $cartItem['price']) {
                            Cart::where(['id' => $cartItem['id']])->update(['price' => $variation['price']]);
                        }
                    }
                }
            }
        }
    }

    public static function addAdditionalQueryForCategoryWithSubCategories(
        object|array $request,
        object|array $query, mixed $productAddedBy, mixed $productUserID
    )
    {
        if ($request->has('category_ids') && !empty($request['category_ids']) && is_array($request['category_ids'])) {
            $getCategories = Category::whereIn('id', ($request['category_ids'] ?? [0]))->get();
            $getSubCategories = Category::whereIn('id', ($request['sub_category_ids'] ?? [0]))->get();
            $getSubSubCategories = Category::whereIn('id', ($request['sub_sub_category_ids'] ?? [0]))->get();
        } else {
            $getCategories = Category::whereIn('id', [$request['category_id']])->get();
            $getSubCategories = Category::whereIn('id', [$request['sub_category_id']])->get();
            $getSubSubCategories = Category::whereIn('id', [$request['sub_sub_category_id']])->get();
        }

        $filteredSubCategories = $getSubCategories->filter(function ($subCategory) use ($getSubSubCategories) {
            return !$getSubSubCategories->pluck('parent_id')->contains($subCategory->id);
        });

        $filteredCategories = $getCategories->filter(function ($category) use ($getSubCategories) {
            return !$getSubCategories->pluck('parent_id')->contains($category->id);
        });

        $filteredCategoryIds = $filteredCategories->pluck('id')->toArray();
        $filteredSubCategoryIds = $filteredSubCategories->pluck('id')->toArray();
        $filteredSubSubCategoryIds = $getSubSubCategories->pluck('id')->toArray();

        $getCategoryWiseProductIds = [];

        if (!empty($filteredCategoryIds)) {
            $getCategoryWiseProductIds = array_merge($getCategoryWiseProductIds, self::addAdditionalQueryForCategoryProduct(
                request: $request,
                query: Product::whereIn('category_id', $filteredCategoryIds),
                productAddedBy: $productAddedBy,
                productUserID: $productUserID
            ));
        }

        if (!empty($filteredSubCategoryIds)) {
            $getCategoryWiseProductIds = array_merge($getCategoryWiseProductIds, self::addAdditionalQueryForCategoryProduct(
                request: $request,
                query: Product::whereIn('sub_category_id', $filteredSubCategoryIds),
                productAddedBy: $productAddedBy,
                productUserID: $productUserID
            ));
        }

        if (!empty($filteredSubSubCategoryIds)) {
            $getCategoryWiseProductIds = array_merge($getCategoryWiseProductIds, self::addAdditionalQueryForCategoryProduct(
                request: $request,
                query: Product::whereIn('sub_sub_category_id', $filteredSubSubCategoryIds),
                productAddedBy: $productAddedBy,
                productUserID: $productUserID
            ));
        }

        return $query->whereIn('id', $getCategoryWiseProductIds);
    }

    public static function addAdditionalQueryForCategoryProduct(object|array $request, object|array $query, mixed $productAddedBy = null, mixed $productUserID = null)
    {
        return $query
            ->when(!empty($productAddedBy) && $productAddedBy == 'admin', function ($query) use ($productAddedBy) {
                return $query->where(['added_by' => $productAddedBy]);
            })
            ->when(!empty($productUserID) && $productAddedBy == 'seller', function ($query) use ($productUserID, $productAddedBy) {
                return $query->where(['added_by' => $productAddedBy, 'user_id' => $productUserID]);
            })
            ->when(isset($request['product_type']) && in_array($request['product_type'], ['physical', 'digital']), function ($query) use ($request) {
                return $query->where(['product_type' => $request['product_type']]);
            })->pluck('id')->toArray();
    }

    public static function getInitialProductCombineOptions($arrays, $prefix = [])
    {
        $result = [];
        if (empty($arrays)) {
            $result[] = $prefix;
        } else {
            $first = array_shift($arrays);
            foreach ($first as $item) {
                $result = array_merge($result, self::getInitialProductCombineOptions($arrays, array_merge($prefix, [$item])));
            }
        }
        return $result;
    }

    public static function getInitialProductQuantity($product): array
    {
        $cartList = CartManager::getCartListQuery();
        $firstVariant = '';
        $firstVariantInCart = false;

        $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $product['unit_price']);
        $price = $product['unit_price'] - $discount;

        if ($product['product_type'] == 'digital') {
            $digitalVariation = DigitalProductVariation::where([
                'product_id' => $product['id'],
                'variant_key' => $product['digitalVariation']?->first()?->variant_key ?? ""
            ])->first();

            if ($digitalVariation) {
                $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $digitalVariation['price'], variant: $digitalVariation['variant_key']);
                $price = $digitalVariation['price'] - $discount;
                $discountedUnitPrice = $digitalVariation['price'] - $discount;
                $unit_price = $digitalVariation['price'];
                $quantity = $digitalVariation['price'];

                foreach ($cartList as $cartItem) {
                    if ($cartItem['product_id'] == $product['id'] && $cartItem['variant'] == $product['digitalVariation']?->first()?->variant_key) {
                        $firstVariant = $cartItem['variant'];
                        $firstVariantInCart = true;
                    }
                }
            }
        } else {
            $productColors = json_decode($product['colors'], true) ?? [];
            $productChoiceOptions = json_decode($product['choice_options'], true) ?? [];

            $getColors = Color::whereIn('code', $productColors)->get();

            $possibleVariant = [];
            $allOptions = [];

            try {
                foreach ($productChoiceOptions as $choice) {
                    $allOptions[] = $choice['options'];
                }

                $optionCombinations = self::getInitialProductCombineOptions($allOptions);
                foreach ($productColors as $color) {
                    $colorName = $getColors->firstWhere('code', $color)->name;

                    foreach ($optionCombinations as $combination) {
                        $possibleVariant[] = $colorName . '-' . implode('-', $combination);
                    }
                }
            } catch (Exception $e) {
            }

            $firstVariant = collect($possibleVariant)->first() ?? '';
            $variations = json_decode($product?->variation ?? '', true);
            $checkVariant = collect($variations)->where('type', $firstVariant)->first();

            if ($checkVariant) {
                $discount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $checkVariant['price'], variant: $firstVariant);
                $price = $checkVariant['price'] - $discount;
                $firstVariantInCart = true;
            }
        }

        $initialProduct = $cartList->where('product_id', $product['id'])->where('variant', $firstVariant)->first();
        $initialProductQuantity = $initialProduct['quantity'] ?? $product['minimum_order_qty'];

        $restockRequestStatus = 0;
        if (auth('customer')->check()) {
            $restockRequestStatus = (int)(RestockProduct::where([
                    'product_id' => $product['id'],
                    'variant' => $firstVariant,
                ])
                    ->whereHas('restockProductCustomers', function ($query) {
                        return $query->where('customer_id', auth('customer')->id());
                    })->whereHas('product', function ($query) {
                        return $query->active();
                    })
                    ->count() > 0);
        }

        $discountType = getProductPriceByType(product: $product, type: 'discount_type', result: 'string', price: $price + $discount, variant: $firstVariant);
        return [
            'first_variant_in_cart' => $firstVariantInCart,
            'quantity' => $initialProductQuantity,
            'price' => $price,
            'discount' => $discountType == 'flat' ? webCurrencyConverter($discount) : percentInFigures(figure: getProductPriceByType(product: $product, type: 'discount', result: 'value')),
            'discount_type' => $discountType,
            'total_quantity_price' => $price * $initialProductQuantity,
            'variant' => $firstVariant,
            'restock_request_status' => $restockRequestStatus
        ];
    }


    public static function filterQueryForCategoryWithSubCategories(
        object|array $request,
        object|array $query, mixed $productAddedBy = null, mixed $productUserID = null
    )
    {
        if (isset($request['filter_category_ids']) && !empty($request['filter_category_ids']) && is_array($request['filter_category_ids'])) {
            $getCategories = Category::whereIn('id', ($request['filter_category_ids'] ?? [0]))->get();
            $getSubCategories = Category::whereIn('id', ($request['filter_sub_category_ids'] ?? [0]))->get();
            $getSubSubCategories = Category::whereIn('id', ($request['filter_sub_sub_category_ids'] ?? [0]))->get();
        } else {
            $getCategories = Category::whereIn('id', [$request['category_id']])->get();
            $getSubCategories = Category::whereIn('id', [$request['sub_category_id']])->get();
            $getSubSubCategories = Category::whereIn('id', [$request['sub_sub_category_id']])->get();
        }

        $filteredSubCategories = $getSubCategories->filter(function ($subCategory) use ($getSubSubCategories) {
            return !$getSubSubCategories->pluck('parent_id')->contains($subCategory->id);
        });

        $filteredCategories = $getCategories->filter(function ($category) use ($getSubCategories) {
            return !$getSubCategories->pluck('parent_id')->contains($category->id);
        });

        $filteredCategoryIds = $filteredCategories->pluck('id')->toArray();
        $filteredSubCategoryIds = $filteredSubCategories->pluck('id')->toArray();
        $filteredSubSubCategoryIds = $getSubSubCategories->pluck('id')->toArray();

        $getCategoryWiseProductIds = [];

        if (!empty($filteredCategoryIds)) {
            $getCategoryWiseProductIds = array_merge($getCategoryWiseProductIds, self::addAdditionalQueryForCategoryProduct(
                request: $request,
                query: Product::whereIn('category_id', $filteredCategoryIds),
                productAddedBy: $productAddedBy,
                productUserID: $productUserID
            ));
        }

        if (!empty($filteredSubCategoryIds)) {
            $getCategoryWiseProductIds = array_merge($getCategoryWiseProductIds, self::addAdditionalQueryForCategoryProduct(
                request: $request,
                query: Product::whereIn('sub_category_id', $filteredSubCategoryIds),
                productAddedBy: $productAddedBy,
                productUserID: $productUserID
            ));
        }

        if (!empty($filteredSubSubCategoryIds)) {
            $getCategoryWiseProductIds = array_merge($getCategoryWiseProductIds, self::addAdditionalQueryForCategoryProduct(
                request: $request,
                query: Product::whereIn('sub_sub_category_id', $filteredSubSubCategoryIds),
                productAddedBy: $productAddedBy,
                productUserID: $productUserID
            ));
        }

        return $query->whereIn('id', $getCategoryWiseProductIds);
    }

    public static function getSortFilterWhereInArrays(object|array $request): array
    {
        $filterWhereIn = [];
        if (!empty($request['filter_brand_ids'])) {
            $filterWhereIn['brand_id'] = array_values($request['filter_brand_ids']);
        }

        if (!empty($request['filter_shop_ids'])) {
            $filterWhereIn['shop_id'] = array_values($request['filter_shop_ids']);
        }

        if (!empty($request['filter_product_types'])) {
            $filterWhereIn['product_type'] = array_values($request['filter_product_types']);
        }

        if (!empty($request['product_status'])) {
            $filterWhereIn['status'] = array_values($request['product_status']);
        }

        $countries = ProductCountry::filterOf(requestedCountries: $request['filter_storefront_countries'] ?? null);
        if ($countries !== []) {
            $filterWhereIn[StorefrontCatalog::COLUMN] = $countries;
        }

        return $filterWhereIn;
    }

    public static function getPosSearchFilterArray(object|array $request): array
    {
        return [
            'status' => 1,
            'filter_sort_by' => $request['filter_sort_by'] ?? 'latest',
            'filter_category_ids' => $request['filter_category_ids'] ?? [],
            'filter_sub_category_ids' => $request['filter_sub_category_ids'] ?? [],
            'filter_sub_sub_category_ids' => $request['filter_sub_sub_category_ids'] ?? [],
        ];
    }

    public static function getProductDetailsEditImages($product): array
    {
        $images = collect($product->images_full_url ?? []);
        $finalImages = $images;
        if (
            $product->product_type === 'physical' &&
            !empty($product->color_image) &&
            !empty($product->color_images_full_url)
        ) {
            $keys = collect($product->color_images_full_url)
                ->filter(fn($c) => ($c['color'] ?? null) === null)
                ->pluck('image_name.key')
                ->filter();
            if ($keys->isNotEmpty()) {
                $finalImages = $images->whereIn('key', $keys)->values();
            }
        }
        return $finalImages->all();
    }
}
