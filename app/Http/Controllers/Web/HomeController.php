<?php

namespace App\Http\Controllers\Web;

use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Traits\CacheManagerTrait;
use App\Traits\EmailTemplateTrait;
use App\Traits\InHouseTrait;
use App\Utils\CategoryManager;
use App\Http\Controllers\Controller;
use App\Models\DealOfTheDay;
use App\Models\Product;
use App\Services\BannerPlacementService;
use App\Services\ProductCards\OffersInLists;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Utils\ProductManager;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Modules\Auction\app\Enums\AuctionStatus;

class HomeController extends Controller
{
    use InHouseTrait, EmailTemplateTrait;
    use CacheManagerTrait;

    public function __construct(
        private readonly Product                              $product,
        private readonly RobotsMetaContentRepositoryInterface $robotsMetaContentRepo,
    )
    {
    }


    public function index(): View
    {
        return view(VIEW_FILE_NAMES['home'], [
            'robotsMetaContentData' => $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'default']),
            'plainHome' => fn (): array => $this->plainHome(),
        ]);
    }

    /** What the panel holds, asked for by the page only where nobody composed a home. */
    private function plainHome(): array
    {
        $brands = $this->cachePriorityWiseBrandList();
        $homeCategories = $this->cacheHomeCategoriesList();
        $topRatedProducts = $this->cacheTopRatedProductList();
        $latestProductsList = $this->cacheHomePageLatestProductList()->take(8);
        $bestSellProduct = $this->cacheBestSellProductList();
        $recommendedProduct = $this->cacheHomePageRandomSingleProductItem();
        $bannerTypeMainBanner = $this->cacheBannerForTypeMainBanner();
        $bannerTypeMainSectionBanner = $this->cacheBannerTable(bannerType: 'Main Section Banner');
        $topVendorsList = ProductManager::getPriorityWiseTopVendorQuery($this->cacheHomePageTopVendorsList());
        $bannerTypeFooterBanner = $this->cacheBannerTable(bannerType: 'Footer Banner', dataLimit: 10);
        $clearanceSaleProducts = $this->cacheHomePageClearanceSaleProducts();

        $categories = CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting(dataForm: 'home_page');
        $userId = Auth::guard('customer')->user() ? Auth::guard('customer')->id() : 0;
        $flashDeal = ProductManager::getPriorityWiseFlashDealsProductsQuery(userId: $userId);
        $current_date = date('Y-m-d H:i:s');

        $bestSellProduct = $bestSellProduct->count() == 0 ? $latestProductsList : $bestSellProduct;
        $topRatedProducts = $topRatedProducts->count() == 0 ? $bestSellProduct : $topRatedProducts;

        $cards = app(OffersInLists::class);
        $featuredProductsList = ProductManager::getPriorityWiseFeaturedProductsQuery(query: $cards->once(products: $this->product->active())->with(['clearanceSale' => function ($query) {
            return $query->active();
        }]), dataLimit: 12);
        $newArrivalProducts = ProductManager::getPriorityWiseNewArrivalProductsQuery(query: $cards->once(products: $this->product->active())->with(['clearanceSale' => function ($query) {
            return $query->active();
        }]), dataLimit: 8);
        [$topRatedProducts, $latestProductsList, $bestSellProduct] = array_map($cards->eachCardOnce(...), [$topRatedProducts, $latestProductsList, $bestSellProduct]);
        $homeCategories->each(static fn ($category) => $category['products'] = $cards->eachCardOnce(products: collect($category['products'])));

        // Each of them is shown on a card with its brand: read for all the shelves at once.
        EloquentCollection::make(collect([
            $topRatedProducts, $latestProductsList, $bestSellProduct, $clearanceSaleProducts, $featuredProductsList, $newArrivalProducts,
            $flashDeal['flashDealProducts'], ...$homeCategories->map(static fn ($category) => $category['products']),
        ])->flatMap(static fn ($shelf) => collect($shelf instanceof AbstractPaginator ? $shelf->items() : $shelf)->values())->filter())->loadMissing('brand');

        $dealOfTheDay = DealOfTheDay::with(['product' => function ($query) {
            return $query->active()->with(['clearanceSale' => function ($query) {
                return $query->active();
            }]);
        }])
            ->running()
            ->join('products', 'products.id', '=', 'deal_of_the_days.product_id')
            ->select('deal_of_the_days.*', 'products.unit_price')
            ->latest('deal_of_the_days.id')
            ->first();

        $auctionProducts = getWebConfig(name: 'auction_feature_status') ? $this->getHomePageAuctionProductsList() : null;
        if ($auctionProducts && auth('customer')->check()) {
            $auctionProducts->load(['myBid', 'myParticipation']);
        }

        $bannerPlacement = app(BannerPlacementService::class);
        $themeRenderer = app(StorefrontThemeRenderer::class);
        // A merchant can instead place these banners as a theme-builder section, to control where
        // in the page order they sit; the built-in slots stand down so they never render twice.
        $categorySectionBanners = $themeRenderer->pageSectionsRenderBannerType(page: 'home', bannerType: 'Category Section Banner')
            ? collect()
            : $bannerPlacement->getCategorySectionBanners();
        $homePromoBanners = $themeRenderer->pageSectionsRenderBannerType(page: 'home', bannerType: 'Home Promo Banner')
            ? collect()
            : $bannerPlacement->getHomePromoBanners();

        return compact(
            'flashDeal', 'featuredProductsList', 'topRatedProducts', 'bestSellProduct', 'latestProductsList', 'categories', 'brands',
            'dealOfTheDay', 'topVendorsList', 'homeCategories', 'bannerTypeMainBanner', 'bannerTypeMainSectionBanner',
            'current_date', 'recommendedProduct', 'bannerTypeFooterBanner', 'newArrivalProducts', 'clearanceSaleProducts', 'auctionProducts',
            'categorySectionBanners', 'homePromoBanners'
        );
    }

    public function getHomePageAuctionProductsList()
    {
        if (!getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return null;
        }
        return Cache::remember(CACHE_HOME_PAGE_AUCTION_PRODUCTS_LIST, CACHE_FOR_3_HOURS, function () {
            return \Modules\Auction\app\Models\AuctionProduct::active()
                ->whereAuctionCurrentStatus([AuctionStatus::LIVE, AuctionStatus::UPCOMING])
                ->orderByDesc('id')
                ->take(8)
                ->get();
        });
    }

}
