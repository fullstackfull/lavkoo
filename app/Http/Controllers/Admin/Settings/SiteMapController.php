<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Jobs\WritePlatformSitemap;
use App\Services\Seo\PlatformSitemap;
use App\Services\Seo\PublishedSitemap;
use App\Services\Storefront\StorefrontUrl;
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
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SiteMapController extends BaseController
{
    use FileManagerTrait;

    public function __construct(
        private readonly PlatformSitemap  $platformSitemap,
        private readonly PublishedSitemap $publishedSitemap,
        private readonly StorefrontUrl    $storefrontUrl,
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
            'lastTime' => $this->publishedSitemap->lastTime(),
            'unwritableFiles' => array_unique($this->platformSitemap->filesThatCannotBeWritten()),
        ]);
    }

    public function getGenerateAndDownload(Request $request): JsonResponse
    {
        if ($this->isWrittenByAWorker()) {
            WritePlatformSitemap::dispatch(isPublished: false);
            ToastMagic::info(translate('the_sitemap_is_being_written_and_will_be_in_the_list_below'));

            return response()->json(['status' => 1, 'isQueued' => true]);
        }
        $filePath = $this->processGenerateAndDownload(action: 'generate');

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
        $unwritable = $this->platformSitemap->filesThatCannotBeWritten();
        if ($unwritable !== []) {
            ToastMagic::error(translate('the_server_may_not_write_this_file') . ': ' . implode(', ', $unwritable));
        } elseif ($this->isWrittenByAWorker()) {
            WritePlatformSitemap::dispatch(isPublished: true);
            ToastMagic::info(translate('the_sitemap_is_being_written_and_will_be_in_the_list_below'));
        } else {
            $this->processGenerateAndDownload(action: 'upload');
        }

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

    /** @return string the address of the file that was written */
    public function processGenerateAndDownload(string $action): string
    {
        return dynamicStorage('storage/app/public/sitemap/' . $this->platformSitemap->write(isPublished: $action === 'upload'));
    }

    private function isWrittenByAWorker(): bool
    {
        return config('queue.default') !== 'sync';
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
        $sitemapFile->storeAs('public/sitemap', $fileName, 'local');
        foreach ([public_path('sitemap.xml'), base_path('sitemap.xml')] as $publishedPath) {
            File::put($publishedPath, $sitemapContent);
        }
        $this->publishedSitemap->keep(name: PublishedSitemap::FILE, xml: $sitemapContent);
        $this->publishedSitemap->rememberWritten(by: PublishedSitemap::UPLOADED, address: $this->storefrontUrl->root());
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
