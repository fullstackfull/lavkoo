<?php

namespace App\Http\Controllers\Web;

use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Services\Analytics\Analytics;
use App\Models\Author;
use App\Models\BusinessSetting;
use App\Models\FlashDeal;
use App\Models\FlashDealProduct;
use App\Models\PublishingHouse;
use App\Models\StockClearanceSetup;
use App\Services\Catalogue\PriceFilter;
use App\Services\Catalogue\ProductFilterChoices;
use App\Services\Catalogue\ProductFilters;
use App\Traits\LeavesAMissingPage;
use App\Utils\BrandManager;
use App\Utils\CategoryManager;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Services\BrandPageService;
use App\Services\CategoryPageService;
use App\Services\Seo\StorefrontSeo;
use App\Utils\ProductManager;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Throwable;

class ProductListController extends Controller
{
    use LeavesAMissingPage;

    private const SAID_IN_ONE_WORD = [
        'data_from', 'offer_type', 'sort_by', 'page', 'name', 'product_name', 'search', 'search_category_value', 'product_type', 'min_price', 'max_price',
        'category_id', 'sub_category_id', 'sub_sub_category_id', 'brand_id', 'publishing_house_id', 'author_id',
    ];

    public function __construct(
        private readonly CategoryPageService                  $categoryPageService,
        private readonly BrandPageService                     $brandPageService,
        private readonly RobotsMetaContentRepositoryInterface $robotsMetaContentRepo,
    )
    {
    }

    public function products(Request $request)
    {
        $this->dropWhatHasTheWrongShape(request: $request);

        $pageOfOne = $this->pageOfWhatTheAddressNames(request: $request);
        if ($pageOfOne) {
            return $pageOfOne;
        }

        $pageTitle = translate('Products');
        if ($request->has('publishing_house_id')) {
            $pageTitle = PublishingHouse::firstWhere('id', $request['publishing_house_id'])?->name .' '.translate('Products');
        }
        if ($request->has('author_id')) {
            $pageTitle = Author::firstWhere('id', $request['author_id'])?->name .' '.translate('Products');
        }

        return self::default_theme(request: $request, pageType: 'default', pageTitle: $pageTitle);
    }

    /** A word where a list is asked for, or a list where a word is, says nothing the list of products can be narrowed by: it is left out, and the rest stands. */
    private function dropWhatHasTheWrongShape(Request $request): void
    {
        foreach ($request->query() as $name => $value) {
            if (str_ends_with($name, '_ids') ? !is_array($value) : is_array($value) && in_array($name, self::SAID_IN_ONE_WORD, true)) {
                $request->query->remove($name);
            }
        }
    }

    /**
     * An address that holds the number of a department or of a brand is the page of that department or brand: the tiles of a composed home page lead here
     * like that, and so do the banners. Its number is read at whatever depth the department stands. A list drawn from something else stays what it is.
     */
    private function pageOfWhatTheAddressNames(Request $request): View|JsonResponse|Redirector|RedirectResponse|null
    {
        $drawnFrom = $request['data_from'] ?: 'default';

        $category = in_array($drawnFrom, ['default', 'category'], true) ? $this->categoryPageService->resolveCategory(request: $request) : null;
        if ($category) {
            return $this->pageOfACategory(request: $request, category: $category);
        }

        $brand = in_array($drawnFrom, ['default', 'brand'], true) && is_numeric($request['brand_id']) ? Brand::active()->find($request['brand_id']) : null;

        return $brand ? $this->pageOfABrand(request: $request, brand: $brand) : null;
    }

    public function getBrandProductsView(Request $request, $slug)
    {
        $brand = Brand::active()->ledToBy($slug)->with(['seo'])->first();
        if (!$brand) {
            Toastr::warning(translate('brand_not_found'));
            return $this->leaveTheMissingPage();
        }

        return $this->pageOfABrand(request: $request, brand: $brand);
    }

    private function pageOfABrand(Request $request, Brand $brand): View|JsonResponse|Redirector|RedirectResponse
    {
        $dataForm = 'brand';
        $request->merge(['data_from' => $dataForm]);
        $request->merge(['brand_id' => $brand['id']]);
        return self::getProductsListPage(
            request: $request,
            pageType: $dataForm,
            pageTitle: str_replace(':name', ucwords(str_replace(['-', '_'], ' ', $brand['name'])), translate('products_of_a_name')),
            metaData: $brand?->seo,
            brand: $brand,
        );
    }

    public function getCategoryProductsView(Request $request, $slug)
    {
        $category = Category::ledToBy($slug)->with(['seo'])->first();
        if (!$category) {
            Toastr::warning(translate('category_not_found'));
            return $this->leaveTheMissingPage();
        }

        return $this->pageOfACategory(request: $request, category: $category);
    }

    private function pageOfACategory(Request $request, Category $category): View|JsonResponse|Redirector|RedirectResponse
    {
        $dataForm = 'category';
        $request->merge(['data_from' => $dataForm]);

        if ($category['position'] == 0) {
            $request->merge(['category_id' => $category['id']]);
        } else if ($category['position'] == 1) {
            $request->merge(['sub_category_id' => $category['id']]);
        } else if ($category['position'] == 2) {
            $request->merge(['sub_sub_category_id' => $category['id']]);
        }
        return self::getProductsListPage(
            request: $request,
            pageType: $dataForm,
            pageTitle: str_replace(':name', ucwords(str_replace(['-', '_'], ' ', $category['name'])), translate('products_of_a_name')),
            metaData: $category?->seo
        );
    }

    public function getFeaturedProductsView(Request $request)
    {
        $request->merge(['data_from' => 'featured']);
        return self::getProductsListPage(
            request: $request,
            pageType: 'featured',
            pageTitle: translate('featured_Products'),
            metaData: $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'featured-products'])
        );
    }

    public function getFeaturedDealProductsView(Request $request)
    {
        $featuredDeal = FlashDeal::where(['deal_type' => 'feature_deal', 'status' => 1])->whereDate('start_date', '<=', date('Y-m-d'))
            ->whereDate('end_date', '>=', date('Y-m-d'))->with(['seo'])->first();
        $request->merge(['offer_type' => 'featured_deal']);
        return self::getProductsListPage(
            request: $request,
            offerType: 'featured_deal',
            pageTitle: translate('Featured_Deal_Products'),
            metaData: $featuredDeal?->seo
        );
    }

    public function getLatestProductsView(Request $request)
    {
        $request->merge(['data_from' => 'latest']);
        return self::getProductsListPage(
            request: $request,
            pageType: 'latest',
            pageTitle: translate('Latest_Products'),
            metaData: $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'latest-products'])
        );
    }

    public function getBestSellingProductsView(Request $request)
    {
        $request->merge(['data_from' => 'best-selling']);
        return self::getProductsListPage(
            request: $request,
            pageType: 'best-selling',
            pageTitle: translate('best_Selling_Products'),
            metaData: $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'best-selling-products'])
        );
    }

    public function getTopRatedProductsView(Request $request)
    {
        $request->merge(['data_from' => 'top-rated']);
        return self::getProductsListPage(
            request: $request,
            pageType: 'top-rated',
            pageTitle: translate('top_Rated_Products'),
            metaData: $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'top-rated-products'])
        );
    }

    public function getMostFavoriteProductsView(Request $request)
    {
        $request->merge(['data_from' => 'most-favorite']);
        return self::getProductsListPage(
            request: $request,
            pageType: 'most-favorite',
            pageTitle: translate('Most_Favorite_Products'),
            metaData: $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'most-favorite-products'])
        );
    }

    public function getDiscountedProductsView(Request $request)
    {
        $request->merge(['offer_type' => 'discounted']);
        return self::getProductsListPage(
            request: $request,
            pageType: 'discounted',
            pageTitle: translate('Discounted_Products'),
            metaData: $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'discounted-products'])
        );
    }

    public function getClearanceSaleProductsView(Request $request)
    {
        $clearanceConfig = StockClearanceSetup::where(['setup_by' => 'admin'])->with(['seo'])->first();
        $request->merge(['offer_type' => 'clearance_sale']);
        return self::getProductsListPage(
            request: $request,
            pageType: 'clearance_sale',
            pageTitle: translate('Clearance_Sale_Products'),
            metaData: $clearanceConfig?->seo
        );
    }


    public function getProductsListPage(object|array $request, string $pageType = 'default', string $offerType = '', string $pageTitle = '', object|array|null $metaData = null, ?Brand $brand = null)
    {
        return self::default_theme(request: $request, pageType: $pageType, pageTitle: $pageTitle, metaData: $metaData, brand: $brand);
    }

    public function default_theme(object|array $request, string $pageType = 'default', string $pageTitle = '', object|array|null $metaData = null, ?Brand $brand = null): View|JsonResponse|Redirector|RedirectResponse
    {
        // One reader for the two ends of the range (PriceFilter): a word is not a price, and `'banana' > '5'` is TRUE as a string
        // comparison, so this used to tell a customer who typed a word that their minimum exceeded their maximum. The redirect is
        // RETURNED: it was built and thrown away here, so the toast appeared and the page then rendered the range it had just refused.
        if (PriceFilter::isTheWrongWayRound($request['min_price'] ?? null, $request['max_price'] ?? null)) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => 0,
                    'message' => translate('Minimum_price_should_be_less_than_or_equal_to_maximum_price.'),
                ]);
            }
            Toastr::error(translate('Minimum_price_should_be_less_than_or_equal_to_maximum_price.'));

            return redirect()->back();
        }

        $categories = CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting();
        $activeBrands = BrandManager::getActiveBrandWithCountingAndPriorityWiseSorting();

        $data = self::getProductListRequestData(request: $request);
        $products = ProductManager::getProductListPage(request: $request, perPage: 20)->appends($data);

        // Analytics. Every product list in the storefront — search, category, brand, offers, the
        // ajax filter refresh — comes through here, which is also the only place the RESULT COUNT
        // is known. That count is the point: a search term with healthy volume and zero results is
        // a product the shop should be stocking, and it is invisible to any report that counts
        // searches without counting what they found.
        $this->recordListView(request: $request, pageType: $pageType, results: $products->total());

        if ($request->ajax()) {
            return response()->json([
                'total_product' => $products->total(),
                'html_products' => view('web-views.products._ajax-products', compact('products'))->render()
            ], 200);
        }

        $categoryPageHeader = $this->categoryPageService->getPageHeader(
            category: $this->categoryPageService->resolveCategory(request: $request)
        );
        $brandPageHeader = $this->brandPageService->getPageHeader(brand: $brand, request: $request);
        $shown = match ($pageType) {
            'category' => $categoryPageHeader['category'],
            'brand' => $brand,
            default => null,
        };

        return view(VIEW_FILE_NAMES['products_view_page'], [
            'pageTitleContent' => $pageTitle ?? translate('products'),
            'products' => $products,
            'filterChoices' => app(ProductFilterChoices::class)->ofTheListAt(request: $request),
            'data' => $data,
            'activeBrands' => $activeBrands,
            'categories' => $categories,
            'robotsMetaContentData' => $metaData,
            'categoryPageHeader' => $categoryPageHeader,
            'brandPageHeader' => $brandPageHeader,
            'addressOfThePage' => $shown === null ? null : app(StorefrontSeo::class)->canonicalOfAList(
                url: route($pageType . '-products', ['slug' => $shown->wordInItsAddress()]),
                request: $request,
                page: $products->currentPage(),
            ),
        ]);
    }


    public function getPageSelectedDataByType(Request $request, string $type)
    {
        $resultArray = [];
        if ($type == 'tag' && $request->has('category_ids') && !empty($request['category_ids'])) {
            $resultArray = Category::whereIn('id', $request['category_ids'])->select('id', 'name')->get();
        }

        if ($type == 'publishing_house' && $request->has('publishing_house_id') && !empty($request['publishing_house_id'])) {
            $resultArray = PublishingHouse::where('id', $request['publishing_house_id'])->select('id', 'name')->get();
        }

        if ($type == 'author' && $request->has('author_id') && !empty($request['author_id'])) {
            $resultArray = Author::where('id', $request['author_id'])->select('id', 'name')->get();
        }

        if ($type == 'brand' && $request['data_from'] == 'brand') {
            $resultArray = Brand::where('id', $request['brand_id'])->select('id', 'name')->get();
        }

        return $resultArray;
    }

    function getProductsRatingOneToFiveAsArray($productQuery): array
    {
        $rating_1 = 0;
        $rating_2 = 0;
        $rating_3 = 0;
        $rating_4 = 0;
        $rating_5 = 0;

        foreach ($productQuery as $rating) {
            if (isset($rating->rating[0]['average']) && ($rating->rating[0]['average'] > 0 && $rating->rating[0]['average'] < 2)) {
                $rating_1 += 1;
            } elseif (isset($rating->rating[0]['average']) && ($rating->rating[0]['average'] >= 2 && $rating->rating[0]['average'] < 3)) {
                $rating_2 += 1;
            } elseif (isset($rating->rating[0]['average']) && ($rating->rating[0]['average'] >= 3 && $rating->rating[0]['average'] < 4)) {
                $rating_3 += 1;
            } elseif (isset($rating->rating[0]['average']) && ($rating->rating[0]['average'] >= 4 && $rating->rating[0]['average'] < 5)) {
                $rating_4 += 1;
            } elseif (isset($rating->rating[0]['average']) && ($rating->rating[0]['average'] == 5)) {
                $rating_5 += 1;
            }
        }

        return [
            'rating_1' => $rating_1,
            'rating_2' => $rating_2,
            'rating_3' => $rating_3,
            'rating_4' => $rating_4,
            'rating_5' => $rating_5,
        ];
    }

    public static function getProductListRequestData($request): array
    {
        if ($request->has('product_view') && in_array($request['product_view'], ['grid-view', 'list-view'])) {
            session()->put('product_view_style', $request['product_view']);
        }

        return [
            'id' => $request['id'],
            'name' => $request['name'],
            'brand_id' => $request['brand_id'],
            'category_id' => $request['category_id'],
            'sub_category_id' => $request['sub_category_id'],
            'sub_sub_category_id' => $request['sub_sub_category_id'],
            'data_from' => $request['data_from'],
            'offer_type' => $request['offer_type'],
            'sort_by' => $request['sort_by'],
            'page_no' => $request['page'],
            'min_price' => $request['min_price'],
            'max_price' => $request['max_price'],
            'product_type' => $request['product_type'],
            'shop_id' => $request['shop_id'],
            'author_id' => $request['author_id'],
            'publishing_house_id' => $request['publishing_house_id'],
            'search_category_value' => $request['search_category_value'],
            'product_name' => $request['product_name'],
            'page' => $request['page'] ?? 1,
        ] + array_filter($request->only(keys: ['brand_ids', 'category_ids', 'sub_category_ids', 'sub_sub_category_ids', 'author_ids', 'publishing_house_ids', 'ratings', ...ProductFilters::NAMES]));
    }

    public function getFlashDealsView(Request $request, $id): View|RedirectResponse|JsonResponse
    {
        $request->merge(['offer_type' => 'flash-deals']);
        $request->merge(['flash_deals_id' => $id]);

        if ($request->has('product_name') && $request['product_name'] != '') {
            $request->merge(['data_from' => 'search']);
            $request->merge(['search' => $request['product_name']]);
        }

        $singlePageProductCount = 20;
        $userId = Auth::guard('customer')->user() ? Auth::guard('customer')->id() : 0;
        $flashDeal = ProductManager::getPriorityWiseFlashDealsProductsQuery(id: $id, userId: $userId);

        if (!isset($flashDeal['flashDeal']) || $flashDeal['flashDeal'] == null) {
            Toastr::warning(translate('not_found'));
            return $this->leaveTheMissingPage();
        }

        $data = self::getProductListRequestData(request: $request);
        $categories = CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting(dataForm: 'flash-deals');
        $activeBrands = BrandManager::getActiveBrandWithCountingAndPriorityWiseSorting();

        $products = ProductManager::getProductListPage(request: $request, perPage: 20, type: 'flash-deals')->appends($data);
        $getProductIds = $products->pluck('id')->toArray();

        $allProductsColorList = ProductManager::getProductsColorsArray();
        $tagCategory = $this->getPageSelectedDataByType(request: $request, type: 'tag');
        $tagPublishingHouse = $this->getPageSelectedDataByType(request: $request, type: 'publishing_house');
        $tagProductAuthors = $this->getPageSelectedDataByType(request: $request, type: 'author');
        $tagBrand = $this->getPageSelectedDataByType(request: $request, type: 'brand');
        $paginateCount = ceil($products->count() / $singlePageProductCount);

        if ($request->ajax()) {
            return response()->json([
                'total_product' => $products->total(),
                'html_products' => view(VIEW_FILE_NAMES['products__ajax_partials'], ['products' => $products, 'product_ids' => $getProductIds])->render(),
            ], 200);
        }

        return view(VIEW_FILE_NAMES['flash_deals'], [
            'pageTitleContent' => translate('Flash_Deal_Products'),
            'products' => $products,
            'paginate_count' => $paginateCount,
            'data' => $data,
            'filterChoices' => app(ProductFilterChoices::class)->ofTheListAt(request: $request, type: 'flash-deals'),
            'product_ids' => $getProductIds,
            'activeBrands' => $activeBrands,
            'productCategories' => $categories,
            'allProductsColorList' => $allProductsColorList,
            'deal' => $flashDeal['flashDeal'],
            'tag_category' => $tagCategory,
            'tagPublishingHouse' => $tagPublishingHouse,
            'tagProductAuthors' => $tagProductAuthors,
            'tag_brand' => $tagBrand,
            'singlePageProductCount' => $singlePageProductCount,
            'robotsMetaContentData' => $flashDeal['flashDeal']?->seo
        ]);
    }

    public function getFlashDealsProducts(Request $request): JsonResponse
    {
        // One reader for the two ends of the range (PriceFilter): a word is not a price, and `'banana' > '5'` is TRUE as a string
        // comparison, so this used to tell a customer who typed a word that their minimum exceeded their maximum. The redirect is
        // RETURNED: it was built and thrown away here, so the toast appeared and the page then rendered the range it had just refused.
        // This method answers JSON and nothing else -- every other return in it is a `response()->json()`, and its signature says so.
        // The copy it was made from carried a Toastr-and-redirect branch for a caller that did not send the AJAX header; a toast on a
        // response nobody renders is invisible, and the redirect would not satisfy the declared return type, so the refusal is JSON.
        if (PriceFilter::isTheWrongWayRound($request['min_price'] ?? null, $request['max_price'] ?? null)) {
            return response()->json([
                'success' => 0,
                'message' => translate('Minimum_price_should_be_less_than_or_equal_to_maximum_price.'),
            ]);
        }

        if ($request->has('product_name') && $request['product_name'] != '') {
            $request->merge(['data_from' => 'search']);
            $request->merge(['search' => $request['product_name']]);
        }

        $singlePageProductCount = 20;
        $productListData = ProductManager::getProductListData($request);

        $category = [];
        if ($request['category_ids']) {
            $category = Category::whereIn('id', $request['category_ids'])->get();
        }

        $brands = [];
        if ($request['brand_ids']) {
            $brands = Brand::whereIn('id', $request['brand_ids'])->get();
        }

        $publishingHouse = [];
        if ($request['publishing_house_ids']) {
            $publishingHouse = PublishingHouse::whereIn('id', $request['publishing_house_ids'])->select('id', 'name')->get();
        }

        $productAuthors = [];
        if ($request['author_ids']) {
            $productAuthors = Author::whereIn('id', $request['author_ids'])->select('id', 'name')->get();
        }

        $rating = $request->rating ?? [];
        $productsCount = $productListData->count();
        $paginateCount = ceil($productsCount / $singlePageProductCount);
        $currentPage = $offset ?? Paginator::resolveCurrentPage('page');
        $results = $productListData->forPage($currentPage, $singlePageProductCount);
        $products = new LengthAwarePaginator(items: $results, total: $productsCount, perPage: $singlePageProductCount, currentPage: $currentPage, options: [
            'path' => Paginator::resolveCurrentPath(),
            'appends' => $request->all(),
        ]);

        $data = [
            'id' => $request['id'],
            'name' => $request['name'],
            'data_from' => $request['data_from'],
            'sort_by' => $request['sort_by'],
            'page_no' => $request['page'],
            'min_price' => $request['min_price'],
            'max_price' => $request['max_price'],
            'product_type' => $request['product_type'],
            'search_category_value' => $request['search_category_value'],
        ];
        if ($request->has('shop_id')) {
            $data['shop_id'] = $request['shop_id'];
        }

        return response()->json([
            'html_products' => view('theme-views.product._ajax-products', [
                'products' => $products,
                'paginate_count' => $paginateCount,
                'page' => $request['page'] ?? 1,
                'request_data' => $request->all(),
                'singlePageProductCount' => $singlePageProductCount,
                'data' => $data,
            ])->render(),
            'html_tags' => view('theme-views.product._selected_filter_tags', [
                'tags_category' => $category,
                'tags_brands' => $brands,
                'rating' => $rating,
                'publishingHouse' => $publishingHouse,
                'productAuthors' => $productAuthors,
                'sort_by' => $request['sort_by'],
            ])->render(),
            'products_count' => $productsCount,
            'products' => $products,
            'singlePageProductCount' => $singlePageProductCount,
        ]);
    }

    /**
     * Record what this list page was: a search, a category, a brand, or a plain browse.
     *
     * @param  object|array  $request
     */
    private function recordListView(object|array $request, string $pageType, int $results): void
    {
        $analytics = app(Analytics::class);
        $term = trim((string) ($request['name'] ?? $request['product_name'] ?? $request['search'] ?? ''));

        if ($term !== '') {
            $analytics->searchPerformed(term: $term, results: $results, properties: [
                'category' => $request['search_category_value'] ?? null,
                'sort_by' => $request['sort_by'] ?? null,
            ]);

            return;
        }

        if ($pageType === 'category') {
            $categoryId = $request['sub_sub_category_id'] ?? $request['sub_category_id'] ?? $request['category_id'] ?? null;
            if ($categoryId) {
                $analytics->categoryViewed(categoryId: (int) $categoryId, properties: ['results' => $results]);

                return;
            }
        }

        if ($pageType === 'brand' && ($request['brand_id'] ?? null)) {
            $analytics->brandViewed(brandId: (int) $request['brand_id']);
        }
    }
}
