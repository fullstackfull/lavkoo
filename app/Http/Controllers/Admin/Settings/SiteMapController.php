<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\BusinessPage;
use App\Services\Seo\StorefrontRobotsFile;
use App\Services\Seo\StorefrontSitemap;
use App\Traits\FileManagerTrait;
use App\Utils\FileManagerLogic;
use App\Utils\PlainFileName;
use App\Utils\SitemapXml;
use Carbon\Carbon;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Blog\app\Models\Blog;
use Spatie\Sitemap\SitemapGenerator;
use Spatie\Sitemap\Tags\Url;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SiteMapController extends BaseController
{
    use FileManagerTrait;

    public function __construct(
        private readonly ProductRepositoryInterface $productRepo,
        private readonly ShopRepositoryInterface    $shopRepo,
        private readonly StorefrontSitemap          $storefrontSitemap,
        private readonly StorefrontRobotsFile       $robotsFile,
    )
    {
            // Slice 4 of the staff country scopes (GCC-14c): a restricted employee reaches only the products of their own countries on
        // these screens, and only the themes of their own markets. Inert while the switch is off.
        $this->middleware(ScopePromotionsToStaffCountries::class);
}

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        if (!File::isDirectory(storage_path('app/public/sitemap'))) {
            File::makeDirectory(storage_path('app/public/sitemap'));
        }
        $siteMapList = self::getAllSitemapFiles(directory: storage_path('app/public/sitemap'));
        $collection = new Collection($siteMapList);
        $dataLimit = PagedList::sizeOrTheShopsDefault();
        $currentPage = $offset ?? Paginator::resolveCurrentPage('page');
        $totalSize = $collection->count();
        $results = $collection->forPage($currentPage, $dataLimit);
        $paginatedData = new LengthAwarePaginator(items: $results, total: $totalSize, perPage: $dataLimit, currentPage: $currentPage, options: [
            'path' => Paginator::resolveCurrentPath(),
        ]);

        return view('admin-views.seo-settings.sitemap', [
            'siteMapList' => $paginatedData,
        ]);
    }

    public function getGenerateAndDownload(Request $request): JsonResponse
    {
        $filePath = self::processGenerateAndDownload(action: 'generate');
        return response()->json([
            'status' => 1,
            'filePath' => $filePath,
            'fileName' => $filePath,
        ]);
    }

    public function getGenerateAndUpload(Request $request): BinaryFileResponse|RedirectResponse
    {
        if (config('app.mode') == 'demo') {
            ToastMagic::error(translate('you_can_not_update_this_on_demo_mode'));
            return redirect()->back();
        }
        self::processGenerateAndDownload(action: 'upload');
        return redirect()->route('admin.seo-settings.sitemap');
    }

    public function getAllSitemapFiles($directory): array
    {
        $files = scandir($directory);
        $fileDetails = [];

        foreach ($files as $file) {
            if ($file != '.' && $file != '..') {
                $filePath = $directory . '/' . $file;
                $createdTime = Carbon::createFromTimestamp(filectime($filePath));
                $modifiedTime = Carbon::createFromTimestamp(filemtime($filePath));
                $fileDetails[] = [
                    'name' => $file,
                    'size' => FileManagerLogic::formatBytes(filesize($filePath)),
                    'path' => asset('storage/app/public/sitemap/' . $file),
                    'created_at' => $createdTime,
                    'modified_at' => $modifiedTime,
                ];
            }
        }
        usort($fileDetails, function($a, $b) {
            return $b['modified_at'] <=> $a['modified_at'];
        });
        return $fileDetails;
    }

    public function processGenerateAndDownload(string $action)
    {
        Artisan::call('file:permission');

        // The platform file is the default storefront's, so every address in it is a bare one, whatever address the panel is open at.
        url()->formatPathUsing(static fn (string $path): string => $path);

        $currentTime = Carbon::now();
        $generator = SitemapGenerator::create(url('/'));
        $generator->shouldCrawl(function ($url) {
            return !str_contains($url, '/products')
                && !str_contains($url, '/product')
                && !str_contains($url, '/vendor-shop');
        });

        // Installed languages drive hreflang alternates: with more than one language, each product URL
        // advertises its per-language variants so AR/EN pages stop competing in search.
        $languages = collect(getWebConfig(name: 'language') ?? [])->pluck('code')->filter()->values();

        // The platform file is the default storefront's sitemap: while the markets are on it lists that storefront's own products, so no
        // other market's product is advertised under the bare address. While they are off it is every active product, as it always was.
        $productsUrl = $this->storefrontSitemap->defaultStorefrontSlugs();
        foreach ($productsUrl as $productSingleUrl) {
            $productUrl = route('product', ['slug' => $productSingleUrl]);
            $urlObject = Url::create($productUrl)
                ->setLastModificationDate($currentTime)
                ->setChangeFrequency('weekly')
                ->setPriority(0.8);
            if ($languages->count() > 1) {
                foreach ($languages as $languageCode) {
                    $urlObject->addAlternate($productUrl . '?language=' . $languageCode, $languageCode);
                }
            }
            $generator->getSitemap()->add($urlObject);
        }

        $blogsUrl = Blog::active()->where('is_published', 1)->pluck('slug');
        foreach ($blogsUrl as $blogSingleUrl) {
            $urlObject = Url::create(route('frontend.blog.details', ['slug' => $blogSingleUrl]))
                ->setLastModificationDate($currentTime)
                ->setChangeFrequency('weekly')
                ->setPriority(0.8);
            $generator->getSitemap()->add($urlObject);
        }

        $urlObject = Url::create(route('vendors'))
            ->setLastModificationDate($currentTime)
            ->setChangeFrequency('weekly')
            ->setPriority(0.8);
        $generator->getSitemap()->add($urlObject);

        $urlObject = Url::create(route('vendor-shop', ['slug' => getInHouseShopConfig(key:'slug')]))
            ->setLastModificationDate($currentTime)
            ->setChangeFrequency('weekly')
            ->setPriority(0.8);
        $generator->getSitemap()->add($urlObject);

        $shopsUrl = $this->shopRepo->getListWithScope(scope: 'active', dataLimit: 'all')->pluck('slug');
        foreach ($shopsUrl as $shopSingleUrl) {
            $urlObject = Url::create(route('vendor-shop', ['slug' => $shopSingleUrl]))
                ->setLastModificationDate($currentTime)
                ->setChangeFrequency('weekly')
                ->setPriority(0.8);
            $generator->getSitemap()->add($urlObject);
        }

        $policyPagesUrl = [
            route('brands'),
            route('vendors'),
            route('home'),
            route('categories'),
            route('contacts'),
            route('helpTopic'),
            route('products'),
            route('discounted-products'),
            route('track-order.index'),
        ];

        foreach ($policyPagesUrl as $policyPage) {
            $urlObject = Url::create($policyPage)
                ->setLastModificationDate($currentTime)
                ->setChangeFrequency('weekly')
                ->setPriority(0.8);
            $generator->getSitemap()->add($urlObject);
        }

        $businessPages = BusinessPage::where('status', 1)->get();
        foreach ($businessPages as $businessPage) {
            $urlObject = Url::create(route('business-page.view', ['slug' => $businessPage['slug']]))
                ->setLastModificationDate($currentTime)
                ->setChangeFrequency('weekly')
                ->setPriority(0.8);
            $generator->getSitemap()->add($urlObject);
        }

        $generator->hasCrawled(function (Url $url) use ($currentTime) {
            $url->setPriority(0.8)
                ->setLastModificationDate($currentTime)
                ->setChangeFrequency('weekly');
            return $url;
        });

        $directory = storage_path('app/public/sitemap');
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0777, true, true);
        }

        $stamp = Str::slug(Carbon::now());
        $fileName = 'sitemap-' . $stamp . '.xml';
        $generator->writeToFile(storage_path('app/public/sitemap/' . $fileName));

        // One file for each other market that is live, each holding only its own products under its own addresses. None while the
        // markets are switched off, so the panel writes the single file it writes today.
        $storefrontFiles = $this->storefrontSitemap->files(at: $currentTime, stamp: $stamp);
        foreach ($storefrontFiles as $storefrontFile => $xml) {
            File::put($directory . '/' . $storefrontFile, $xml);

            if ($action == 'upload') {
                File::put(public_path($storefrontFile), $xml);
            }
        }

        if ($action == 'upload') {
            $generator->writeToFile(public_path('sitemap.xml'));
            $generator->writeToFile(base_path('sitemap.xml'));

            // Only here, and only on an upload: this is the one moment the stamped per-market names are known AND the files are actually
            // fetchable at the web root. A generate-and-download leaves them in storage, where advertising them would name addresses that
            // answer nothing.
            $this->robotsFile->publish(sitemapFileNames: ['sitemap.xml', ...array_keys($storefrontFiles)]);
        } else{
            return dynamicStorage('storage/app/public/sitemap/' . $fileName);
        }
    }

    public function getDownload(Request $request): BinaryFileResponse|RedirectResponse
    {
        $filePath = $this->sitemapFilePath(encodedName: $request['path']);
        if ($filePath !== null) {
            return response()->download($filePath);
        }
        return redirect()->route('admin.seo-settings.sitemap');
    }

    public function getUpload(Request $request): RedirectResponse
    {
        $sitemapFile = $request->file('xml_file');
        $sitemapContent = $sitemapFile instanceof UploadedFile && $sitemapFile->isValid() && strtolower($sitemapFile->getClientOriginalExtension()) === 'xml'
            ? (string)file_get_contents($sitemapFile->getRealPath())
            : '';

        if (!SitemapXml::isSitemap(xml: $sitemapContent)) {
            ToastMagic::error(translate('Please_upload_a_xml_file'));
            return redirect()->route('admin.seo-settings.sitemap');
        }

        $fileName = 'sitemap-' . Str::slug(Carbon::now()) . '.xml';
        $sitemapFile->storeAs('public/sitemap', $fileName);
        foreach ([public_path('sitemap.xml'), base_path('sitemap.xml')] as $publishedPath) {
            File::put($publishedPath, $sitemapContent);
        }
        ToastMagic::success(translate('successfully_upload'));
        return redirect()->route('admin.seo-settings.sitemap');
    }

    public function getDelete(Request $request): RedirectResponse
    {
        $filePath = $this->sitemapFilePath(encodedName: $request['path']);
        if ($filePath !== null) {
            File::delete($filePath);
            ToastMagic::success(translate('successfully_delete'));
        }
        return redirect()->route('admin.seo-settings.sitemap');
    }

    /** The stored sitemap the list names: the name is one plain segment of the sitemap directory, never a path (the link carries it base64-encoded). */
    private function sitemapFilePath(mixed $encodedName): ?string
    {
        $decodedName = is_string($encodedName) ? base64_decode(string: $encodedName, strict: true) : null;
        $fileName = PlainFileName::of(name: $decodedName);
        $filePath = $fileName === null ? null : storage_path('app/public/sitemap/' . $fileName);

        return $filePath !== null && is_file($filePath) ? $filePath : null;
    }
}
