<?php

namespace App\Console\Commands;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

class GenerateAdminRoutesJson extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'generate:admin-routes-json {--check : Write nothing and fail when the index and the pages of the panel differ}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Collect all registered GET routes under /admin (excluding AJAX) and output as JSON with Blade view paths and keywords';

    private const KEYWORDS_DELIMITER = "\x1F";

    /** Pages whose own heading says too little, the same as another one's, or one thing here and another there, when it is read away from the page. */
    private const NAMES_IN_THE_SEARCH = [
        'admin/accounting/odoo/taxes/report' => 'tax_report_of_a_company',
        'admin/accounting/odoo/taxes/sources' => 'tax_sources',
        'admin/accounting/odoo/taxes/who' => 'tax_who_sells_and_pays',
        'admin/accounting/odoo/trade/units' => 'odoo_trade_units',
        'admin/business-settings/inhouse-shop' => 'inhouse_shop',
        'admin/business-settings/inhouse-shop/setup' => 'Shop_Settings',
        'admin/delivery-man/withdraw-list' => 'delivery_Man_Withdraw_Request_List',
        'admin/notification-accounts' => 'notification_accounts_per_market',
        'admin/odoo/expenses/new' => 'add_an_expense',
        'admin/odoo/expenses/quick' => 'photograph_a_bill',
        'admin/odoo/stock-and-orders/deliveries' => 'deliveries_in_odoo',
        'admin/odoo/stock-and-orders/sales' => 'how_sales_are_told',
        'admin/odoo/stock-and-orders/set-aside' => 'set_aside',
        'admin/pages-and-media/add' => 'Add_New_Page',
        'admin/pages-and-media/vendor-registration-settings/business-process' => 'business_Process',
        'admin/pages-and-media/vendor-registration-settings/download-app' => 'download_App',
        'admin/pages-and-media/vendor-registration-settings/faq' => 'questions_a_new_vendor_asks',
        'admin/pages-and-media/vendor-registration-settings/index' => 'vendor_Registration',
        'admin/pages-and-media/vendor-registration-settings/with-us' => 'Why_Sell_With_Us',
        'admin/third-party/firebase-configuration/setup' => 'Firebase_Configuration',
        'admin/third-party/social-login/view' => 'Social_Media_Login',
        'admin/third-party/withdraw-method/add' => 'Add_Withdraw_method',
        'admin/vendors/withdraw-list' => 'vendor_Withdraw_Request',
    ];

    /**response
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $adminRoutes = $this->getAdminRoutes();
        $items = $this->processRoutes($adminRoutes);
        $items = array_merge($this->additionalItemsWithoutKeywords(), $items);
        $items = array_merge($items, $this->pagesOfTheAbsentAuctionAddon(foundUris: array_column($items, 'uri')));

        if ($this->option('check')) {
            return $this->sayWhereTheIndexDiffers(items: $items);
        }

        $this->generateAndSaveJsonFiles($items);

        return self::SUCCESS;
    }

    private function sayWhereTheIndexDiffers(array $items): int
    {
        $pages = collect($items)->filter(fn (array $item): bool => !empty($item['page_title']))->pluck('uri');
        $index = collect(json_decode(File::get(public_path('json/admin/admin_formatted_routes.json')), true));
        $withWords = array_column(json_decode(File::get(public_path('json/admin/lang/en.json')), true), 'key');
        $wordless = $index->whereNotIn('key', $withWords)->pluck('uri');
        $indexed = $index->pluck('uri');
        $pages->diff($indexed)->each(fn (string $uri) => $this->error("The search does not know {$uri}"));
        $indexed->diff($pages)->each(fn (string $uri) => $this->error("The search leads to {$uri}, which is no page"));
        $wordless->each(fn (string $uri) => $this->error("The search finds {$uri} by no word"));

        return $pages->diff($indexed)->isEmpty() && $indexed->diff($pages)->isEmpty() && $wordless->isEmpty() ? self::SUCCESS : self::FAILURE;
    }

    /** The routes of an add-on that is not in this checkout are not registered; what the index says of its pages stays, and the search hides them until it is published. */
    private function pagesOfTheAbsentAuctionAddon(array $foundUris): array
    {
        [$path, $langPath] = [public_path('json/admin/admin_formatted_routes.json'), public_path('json/admin/lang/en.json')];
        if (File::isDirectory(base_path('Modules/Auction')) || !File::exists($path) || !File::exists($langPath)) {
            return [];
        }

        $words = array_column(json_decode(File::get($langPath), true) ?? [], 'keywords', 'key');

        return collect(json_decode(File::get($path), true) ?? [])
            ->filter(fn (array $page): bool => Str::contains($page['uri'], ['admin/auction/', 'auction-config']) && !in_array($page['uri'], $foundUris, true))
            ->map(fn (array $page): array => $page + ['keywords' => implode(self::KEYWORDS_DELIMITER, array_keys($words[$page['key']] ?? []))])
            ->all();
    }


    private function getAdminRoutes(): Collection
    {
        $routes = Route::getRoutes();
        return collect($routes->getRoutesByMethod()['GET'] ?? [])
            ->filter(function ($route) {
                return Str::startsWith($route->uri(), 'admin')
                    && !Str::startsWith($route->uri(), 'admin/component')
                    && !Str::startsWith($route->uri(), 'admin/ajax')
                    && !Str::contains($route->getActionName(), 'Ajax')
                    && !collect($route->middleware())->contains('api')
                    && !in_array($route->uri(), $this->avoidRoutes());
            });
    }

    private function avoidRoutes(): array
    {
        return [
            'admin/blog/edit',
            'admin/vat-tax',
            'admin/report/get-tax-details',
            'admin/addon', // the same page as admin/system-setup/addon
            'admin/pages-and-media/update', // opens with the page that is chosen in the list
            'admin/report/vendor-tax-report', // opens with the vendor who is chosen in the report of all of them
        ];
    }


    private function processRoutes($adminRoutes)
    {
        return $adminRoutes->map(function ($route) {
            $viewPath = $this->getBladePathFromController($route);

            if (!$viewPath) {
                return null;
            }
            // skip dynamic route parameters
            if (preg_match('/{[^}]+}/', $route->uri())) {
                return '';
            }
            $fullPath = $this->getFullViewPath($viewPath);
            $keywords = File::exists($fullPath) ? $this->extractKeywordsFromView($fullPath) : '';
            $pageTitle = self::NAMES_IN_THE_SEARCH[$route->uri()]
                ?? (File::exists($fullPath) ? $this->extractPageTitleFromView($fullPath) : $this->getRouteName($route->getName()));
            return [
                'page_title' => $pageTitle,
                'page_title_value' => $pageTitle,
                'key' => base64_encode($route->uri()),
                'uri' => $route->uri(),
                'uri_count' => count(explode('/', $route->uri())),
                'method' => in_array('GET', $route->methods()) ? 'GET' : $route->methods()[0],
                'view' => $viewPath,
                'keywords' => $keywords,
                "priority" => 2,
                "type" => 'page'
            ];
        })
            ->filter()
            ->unique('uri')
            ->values()
            ->all();
    }

    private function getRouteName($actualRouteName): string
    {
        $routeNameParts = explode('.', $actualRouteName);
        if (count($routeNameParts) >= 2) {
            $lastPart = $routeNameParts[count($routeNameParts) - 1];
            $secondLastPart = $routeNameParts[count($routeNameParts) - 2];

            if (strtolower($lastPart) === 'index') {
                $lastPart = 'List';
            }

            $lastPartWords = explode(' ', str_replace(['_', '-'], ' ', $lastPart));
            $secondLastPartWords = explode(' ', str_replace(['_', '-'], ' ', $secondLastPart));
            $allWords = array_merge($secondLastPartWords, $lastPartWords);
            $uniqueWords = [];

            foreach ($allWords as $word) {
                $lowerWord = strtolower($word);
                if (empty($uniqueWords) || strtolower(end($uniqueWords)) !== $lowerWord) {
                    $uniqueWords[] = $word;
                }
            }

            if (count($uniqueWords) > 1 && strtolower($uniqueWords[0]) === strtolower(end($uniqueWords))) {
                array_shift($uniqueWords);
            }

            $uniqueWords = array_filter($uniqueWords, function ($word) {
                return strtolower($word) !== 'rental';
            });

            $routeName = ucwords(implode(' ', $uniqueWords));
        } else {
            $routeName = ucwords(str_replace(['.', '_', '-'], ' ', Str::afterLast($actualRouteName, '.')));
        }
        return $routeName;
    }

    private function generateAndSaveJsonFiles($items): void
    {

        $filteredItems = collect($items)->filter(function ($item) {
            return !empty($item['page_title']);
        });
        $itemsWithoutKeywords = $filteredItems->map(function ($item) {
            return collect($item)->except('keywords')->toArray();
        })->values()->all();

        $langItems = $filteredItems->map(function ($item) {
            $keywords = array_filter(array_map('trim', explode(self::KEYWORDS_DELIMITER, $item['keywords'])), fn ($k) => $k !== '');
            $keywordMap = [];

            foreach ($keywords as $keyword) {
                $processedKey = ucfirst(str_replace('_', ' ', removeSpecialCharacters($keyword)));
                $keywordMap[$keyword] = $processedKey;
            }

            return [
                'key' => $item['key'],
                'page_title' => $item['page_title'],
                'page_title_value' => $item['page_title'],
                'keywords' => $keywordMap,
            ];
        })->values()->all();


        $json = json_encode($itemsWithoutKeywords, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $langJson = json_encode($langItems, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $path = public_path('json/admin/admin_formatted_routes.json');
        $langPath = public_path('json/admin/lang/en.json');

        $this->isDirectoryExists(dirname($path));
        $this->isDirectoryExists(dirname($langPath));

        file_put_contents($path, $json);
        file_put_contents($langPath, $langJson);

        $this->info("Wrote " . count($itemsWithoutKeywords) . " URIs to {$path}");
        $this->info("Wrote " . count($langItems) . " URIs to {$langPath}");
    }


    private function isDirectoryExists($dir): void
    {
        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
    }


    private function getBladePathFromController($route): array|string|null
    {
        $action = $route->getAction();
        $controller = $action['controller'] ?? null;

        if ($controller) {
            return $this->extractViewPathFromControllerMethod($controller);
        } elseif ($route->getAction()['uses'] instanceof \Closure) {
            return $this->extractViewPathFromClosure($route->getAction()['uses']);
        }

        return null;
    }


    private function extractViewPathFromControllerMethod($controllerWithMethod): array|string|null
    {
        [$controllerClass, $method] = explode('@', $controllerWithMethod) + [1 => '__invoke'];

        if (!class_exists($controllerClass) || !method_exists($controllerClass, $method)) {
            return null;
        }

        $reflectionMethod = new \ReflectionMethod($controllerClass, $method);
        $filename = $reflectionMethod->getFileName();
        $startLine = $reflectionMethod->getStartLine();
        $endLine = $reflectionMethod->getEndLine();
        if (!$this->controllerReturnsView($filename, $startLine, $endLine)) {
            return null;
        }

        return $this->extractViewPathFromCode($filename, $startLine, $endLine);
    }


    private function extractViewPathFromClosure(Closure $closure): array|string|null
    {
        $reflectionFunction = new \ReflectionFunction($closure);
        $filename = $reflectionFunction->getFileName();
        $startLine = $reflectionFunction->getStartLine();
        $endLine = $reflectionFunction->getEndLine();

        return $this->extractViewPathFromCode($filename, $startLine, $endLine);
    }

    private function extractViewPathFromCode($filename, $startLine, $endLine): array|string|null
    {
        $file = file($filename);
        $codeBody = implode('', array_slice($file, $startLine - 1, $endLine - $startLine + 1));

        preg_match_all("/view\\(['\"](.*?)['\"]/", $codeBody, $matches);
        $bladePath = collect($matches[1])->first(fn (string $name): bool => !Str::endsWith($name, 'not-migrated')) ?? $matches[1][0] ?? null;

        return $bladePath === null ? null : str_replace('.', '/', $bladePath);
    }


    public function extractIncludedViews(string $viewPath): array
    {
        if (!File::exists($viewPath)) {
            return [];
        }

        $source = File::get($viewPath);

        preg_match_all(
            '/@include\(\s*[\'"]([^\'"]+)[\'"]\s*(?:,.*?)?\)/',
            $source,
            $matches
        );

        return $matches[1] ?? [];
    }


    private function getFullViewPath(string $viewPath): string
    {

        if (File::exists($viewPath)) {
            return $viewPath;
        }

        if (strpos($viewPath, '::') !== false) {
            [$moduleName, $viewName] = explode('::', $viewPath, 2);
            $properModuleName = basename(collect(File::directories(base_path('Modules')))->first(fn (string $directory): bool => strcasecmp(basename($directory), $moduleName) === 0, $moduleName));
            $viewFilePath = str_replace('.', '/', $viewName);

            foreach (['resources', 'Resources'] as $resources) {
                $path = base_path('Modules/' . $properModuleName . '/' . $resources . '/views/' . $viewFilePath . '.blade.php');
                if (File::exists($path)) {
                    return $path;
                }
            }

            if (function_exists('module_path')) {
                try {
                    $moduleViewPath = module_path($properModuleName, 'Resources/views/' . $viewFilePath . '.blade.php');
                    if (File::exists($moduleViewPath)) {
                        return $moduleViewPath;
                    }
                } catch (\Exception $e) {
                    // Continue to next attempt
                }
            }
        }

        // Standard Laravel view path
        $viewFilePath = str_replace('.', '/', $viewPath);
        $fullPath = resource_path('views/' . $viewFilePath . '.blade.php');
        if (File::exists($fullPath)) {
            return $fullPath;
        }

        // PHP view file
        $phpPath = resource_path('views/' . $viewFilePath . '.php');
        if (File::exists($phpPath)) {
            return $phpPath;
        }

        // Index file in directory
        $dirPath = resource_path('views/' . $viewFilePath);
        if (File::exists($dirPath . '/index.blade.php')) {
            return $dirPath . '/index.blade.php';
        }

        // Module views without :: notation
        $modulesBasePath = base_path('Modules');
        if (File::exists($modulesBasePath)) {
            $modules = File::directories($modulesBasePath);

            foreach ($modules as $modulePath) {
                $moduleName = basename($modulePath);
                $moduleViewsPath = $modulePath . '/Resources/views';

                if (File::exists($moduleViewsPath)) {
                    $moduleViewPath = $moduleViewsPath . '/' . $viewFilePath . '.blade.php';
                    if (File::exists($moduleViewPath)) {
                        return $moduleViewPath;
                    }

                    $modulePhpPath = $moduleViewsPath . '/' . $viewFilePath . '.php';
                    if (File::exists($modulePhpPath)) {
                        return $modulePhpPath;
                    }

                    $moduleDirPath = $moduleViewsPath . '/' . $viewFilePath;
                    if (File::exists($moduleDirPath . '/index.blade.php')) {
                        return $moduleDirPath . '/index.blade.php';
                    }
                }

                // Alternative module views path
                $altModuleViewsPath = $modulePath . '/views';
                if (File::exists($altModuleViewsPath)) {
                    $altModuleViewPath = $altModuleViewsPath . '/' . $viewFilePath . '.blade.php';
                    if (File::exists($altModuleViewPath)) {
                        return $altModuleViewPath;
                    }
                }
            }
        }

        // Return the constructed path even if not found (for debugging)
        return $fullPath;
    }

    private function collectTranslateKeys(string $viewPath, array &$visited = []): array
    {
        if (in_array($viewPath, $visited, true)) {
            return [];
        }
        $visited[] = $viewPath;

        if (!File::exists($viewPath)) {
            return [];
        }

        $content = File::get($viewPath);

        preg_match_all('/translate\(\s*[\'"]([^\'"]*?)[\'"]\s*\)/', $content, $matches);

        $keys = [];
        foreach ($matches[1] as $key) {
            $key = trim($key);
            if ($key !== '') {
                $keys[] = $key;
            }
        }

        foreach ($this->collectIncludePaths($content) as $includeViewName) {
            $fullIncludePath = $this->getFullViewPath($includeViewName);
            if (File::exists($fullIncludePath)) {
                $keys = array_merge($keys, $this->collectTranslateKeys($fullIncludePath, $visited));
            }
        }

        return $keys;
    }

    private function collectIncludePaths(string $content): array
    {
        preg_match_all(
            '/@(?:include|includeIf|includeWhen|includeUnless|includeFirst)\(\s*[\'"]([^\'"]+)[\'"]/',
            $content,
            $matches
        );
        return $matches[1] ?? [];
    }

    private function extractPageTitleFromView(string $viewPath): string
    {
        if (!File::exists($viewPath)) {
            return '';
        }

        $title = '';
        $content = File::get($viewPath);

        // The title of a page is one word of the language files, asked for the way translate() asks for it.
        if (preg_match("/@section\\(['\"]title['\"],\\s*(?:ucfirst\\(|ucwords\\()?translate\\(['\"]([^'\"]*)['\"]\\)/", $content, $matches)) {
            return str_replace(['"', ' '], ['', '_'], $matches[1]);
        }

        // Match <span class="page-header-title">...translate('[')...</span>
        if (preg_match_all("/<span[^>]*class=[\"'][^\"']*page-header-title[^\"']*[\"'][^>]*>(.*?)<\/span>/s", $content, $spanMatches)) {
            $translated = [];

            foreach ($spanMatches[1] as $spanContent) {
                if (preg_match_all("/translate\\(['\"]([^'\"]+)['\"]\\)/", $spanContent, $transMatches)) {
                    foreach ($transMatches[1] as $t) {
                        $translated[] = $t;
                    }
                }
            }

            if (!empty($translated)) {
                $title = implode(' ', array_unique($translated));
            }
        }

        $words = preg_split('/\s+/', $title);
        $words = array_unique($words);

        $cleaned = array_map(function ($word) {
            $word = preg_replace('/[^\p{L}\p{N}_\s]/u', '', $word);
            return trim($word);
        }, $words);

        $cleaned = array_filter($cleaned);
        return implode(', ', $cleaned);
    }

    private function controllerReturnsView(string $filename, int $startLine, int $endLine): bool
    {
        $file = file($filename);
        $codeBody = implode('', array_slice($file, $startLine - 1, $endLine - $startLine + 1));


        if (preg_match("/return\s+(view|View)::|\bview\(/i", $codeBody)) {
            if (
                preg_match("/return\s+(response|redirect|new\s+Response|JsonResponse|\\\$this->.*response)/i", $codeBody)
            ) {
                return false;
            }
            return true;
        }

        return false;
    }

    private function extractKeywordsFromView(string $viewPath, array &$processedViews = []): string
    {
        $keys = $this->collectTranslateKeys($viewPath, $processedViews);

        $unique = [];
        foreach ($keys as $key) {
            $unique[$key] = true;
        }

        return implode(self::KEYWORDS_DELIMITER, array_keys($unique));
    }


    private function additionalItemsWithoutKeywords(): array
    {
        $result = [];
        $additionalPages = [
            [
                'page_title' => 'in_House_Product_List',
                'key' => base64_encode('admin/products/list/in-house'),
                'uri' => 'admin/products/list/in-house',
                'uri_count' => count(explode('/', 'admin/products/list/in-house')),
                'method' => 'GET',
                'view' => 'admin-views.product.list',
                'keywords' => ''
            ],
            [
                'page_title' => 'vendor_Product_List',
                'key' => base64_encode('admin/products/list/vendor'),
                'uri' => 'admin/products/list/vendor',
                'uri_count' => count(explode('/', 'admin/products/list/vendor')),
                'method' => 'GET',
                'view' => 'vendor-views.product.list',
                'keywords' => ''
            ],
            ...$this->listsOfTheOrdersByTheirState(),
            ...$this->listsOfTheRefundsByTheirState(),
        ];

        if (function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            $additionalPages = array_merge($additionalPages, $this->auctionAdditionalPages());
        }

        foreach ($additionalPages as $page) {
            $fullPath = $this->getFullViewPath($page['view']);
            $keywords = File::exists($fullPath) && !empty($this->extractKeywordsFromView($fullPath)) ? $this->extractKeywordsFromView($fullPath) : $this->humanizeTranslationKey($page['page_title']);
            $result[] = [
                'page_title' => $page['page_title'],
                'page_title_value' => $page['page_title'],
                'key' => $page['key'],
                'uri' => $page['uri'],
                'uri_count' => $page['uri_count'],
                'method' => $page['method'],
                'view' => $page['view'],
                'keywords' => $keywords
            ];
        }
        return $result;
    }

    private function listsOfTheOrdersByTheirState(): array
    {
        return array_map(
            fn (string $state): array => $this->listOfAState(uri: 'admin/orders/list/' . $state, title: 'orders_list_' . $state, view: 'admin-views.order.list'),
            ['all', 'pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered', 'returned', 'failed', 'canceled'],
        );
    }

    private function listsOfTheRefundsByTheirState(): array
    {
        $titles = [
            'pending' => 'refunds_that_wait_for_your_word',
            'approved' => 'refunds_whose_money_still_has_to_go_back',
            'refunded' => 'refunds_that_were_given_back',
            'rejected' => 'refunds_that_were_refused',
        ];

        return array_map(
            fn (string $state, string $title): array => $this->listOfAState(uri: 'admin/refund-section/refund/list/' . $state, title: $title, view: 'admin-views.refund.list'),
            array_keys($titles),
            $titles,
        );
    }

    private function listOfAState(string $uri, string $title, string $view): array
    {
        return [
            'page_title' => $title,
            'key' => base64_encode($uri),
            'uri' => $uri,
            'uri_count' => count(explode('/', $uri)),
            'method' => 'GET',
            'view' => $view,
            'keywords' => '',
        ];
    }

    private function humanizeTranslationKey(string $key): string
    {
        $key = str_replace('_', ' ', $key);
        return ucwords(strtolower($key));
    }

    private function auctionAdditionalPages(): array
    {
        $auctionListView = 'auction::admin-views.auction.products.index';

        $inhouseStatuses = [
            'all' => 'all_inhouse_Auction_Products',
            'upcoming' => 'upcoming_inhouse_Auction_Products',
            'live' => 'live_inhouse_Auction_Products',
            'ready_to_claim' => 'ready_to_claim_inhouse_Auction_Products',
            'purchase_complete' => 'purchase_complete_inhouse_Auction_Products',
            'ready_to_deliver' => 'ready_to_deliver_inhouse_Auction_Products',
            'on_the_way' => 'on_the_way_inhouse_Auction_Products',
            'delivered' => 'delivered_inhouse_Auction_Products',
            'unsold' => 'unsold_inhouse_Auction_Products',
        ];

        $vendorStatuses = [
            'pending' => 'new_vendor_Auction_Requests',
            'all' => 'all_vendor_Auction_Products',
            'upcoming' => 'upcoming_vendor_Auction_Products',
            'live' => 'live_vendor_Auction_Products',
            'ready_to_claim' => 'ready_to_claim_vendor_Auction_Products',
            'purchase_complete' => 'purchase_complete_vendor_Auction_Products',
            'ready_to_deliver' => 'ready_to_deliver_vendor_Auction_Products',
            'on_the_way' => 'on_the_way_vendor_Auction_Products',
            'delivered' => 'delivered_vendor_Auction_Products',
            'unsold' => 'unsold_vendor_Auction_Products',
        ];

        $pages = [];

        foreach ($inhouseStatuses as $status => $title) {
            $uri = 'admin/auction/products/inhouse/list/' . $status;
            $pages[] = [
                'page_title' => $title,
                'key' => base64_encode($uri),
                'uri' => $uri,
                'uri_count' => count(explode('/', $uri)),
                'method' => 'GET',
                'view' => $auctionListView,
                'keywords' => '',
            ];
        }

        foreach ($vendorStatuses as $status => $title) {
            $uri = 'admin/auction/products/vendors/list/' . $status;
            $pages[] = [
                'page_title' => $title,
                'key' => base64_encode($uri),
                'uri' => $uri,
                'uri_count' => count(explode('/', $uri)),
                'method' => 'GET',
                'view' => $auctionListView,
                'keywords' => '',
            ];
        }

        $staticPages = [
            [
                'page_title' => 'create_Auction_Product',
                'uri' => 'admin/auction/products/add',
                'view' => 'auction::admin-views.auction.products.add.index',
            ],
            [
                'page_title' => 'inhouse_Auction_Sales_Report',
                'uri' => 'admin/auction/inhouse-auction-sales',
                'view' => 'auction::admin-views.auction.sales-report.inhouse-auction-sales',
            ],
            [
                'page_title' => 'vendor_Auction_Sales_Report',
                'uri' => 'admin/auction/vendor-auction-sales',
                'view' => 'auction::admin-views.auction.sales-report.vendor-auction-sales',
            ],
            [
                'page_title' => 'auction_Vat_Tax_Report',
                'uri' => 'admin/auction/get-tax-report',
                'view' => 'auction::admin-views.auction.sales-report.auction-tax-report',
            ],
            [
                'page_title' => 'digital_Payments',
                'uri' => 'admin/auction/entry-fee-payments/digital',
                'view' => 'auction::admin-views.auction.entry-fee-payments.list',
            ],
            [
                'page_title' => 'offline_Payments',
                'uri' => 'admin/auction/entry-fee-payments/offline',
                'view' => 'auction::admin-views.auction.entry-fee-payments.list',
            ],
        ];

        foreach ($staticPages as $page) {
            $pages[] = [
                'page_title' => $page['page_title'],
                'key' => base64_encode($page['uri']),
                'uri' => $page['uri'],
                'uri_count' => count(explode('/', $page['uri'])),
                'method' => 'GET',
                'view' => $page['view'],
                'keywords' => '',
            ];
        }

        return $pages;
    }
}
