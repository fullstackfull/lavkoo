<?php

use App\Models\Color;
use App\Models\LoginSetup;
use App\Models\Shop;
use App\Models\User;
use App\Services\Settings\SettingsInHand;
use App\Services\Storefront\CurrenciesReadForAMarket;
use App\Services\Notification\BrowserPushTopics;
use App\Services\Storefront\AuctionMarkets;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontLegalPages;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Theme\StorefrontBrand;
use App\Utils\Helpers;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;

if (!function_exists('getWebConfig')) {
    function getWebConfig($name): string|object|array|null
    {
        if ($name === 'auction_feature_status'
            && function_exists('getCheckAddonPublishedStatus')
            && !getCheckAddonPublishedStatus(moduleName: 'Auction')) {
            return null;
        }

        // Off for the shopper of a storefront that is not offered auctions, exactly as it is where the add-on is missing. A panel serves no storefront.
        if ($name === 'auction_feature_status' && !app(AuctionMarkets::class)->areOfferedHere()) {
            return null;
        }

        if (in_array($name, StorefrontCurrency::OVERRIDDEN_SETTINGS, true)) {
            $storefrontValue = app(StorefrontCurrency::class)->override(setting: $name);

            if ($storefrontValue !== null) {
                return $storefrontValue;
            }
        }

        // The marketing identity a market may show instead of the platform's (F-13), read here for the same reason the currency is: the
        // name, the logos and the favicon are asked for from about a hundred places -- the website's head and footer, the app's
        // configuration, every e-mail template, the SEO tags -- and one override at the single accessor they all use is the only way the
        // answer cannot differ between two of them. The LEGAL identity is not among these fields and is never read this way: an invoice
        // prints the selling company (F-14), which is `invoice_settings` and `company_web_logo_png`, neither of which a market may override.
        if (in_array($name, StorefrontBrand::FIELDS, true)) {
            $marketBrand = app(StorefrontBrand::class)->shapedOverridesOf();

            if (array_key_exists($name, $marketBrand)) {
                return $marketBrand[$name];
            }
        }

        // One read, through the whole-table cache. There used to be a branch above this one that preferred `Cache::get($name)` for
        // sixteen named settings, and it never fired: nothing in this application has ever written a cache entry under a bare setting
        // name -- `setWebConfigCache()`, despite its name, only shaped a value and returned it. The branch cost an `in_array` and a
        // `Cache::has` on every one of the hundred-odd calls a page makes, and it left `language` and `company_name` as cache keys any
        // other feature could have taken for its own. Round 19 removed it, with the list it read.
        $data = app(SettingsInHand::class)->named(name: (string) $name);
        $config = isset($data) ? shapeWebConfigValue($name, $data) : null;

        return in_array($name, StorefrontPaymentMethods::METHODS, true)
            ? app(StorefrontPaymentMethods::class)->settingInStorefront(method: $name, platformSetting: $config)
            : $config;
    }
}

if (!function_exists('webConfigList')) {
    /**
     * A business setting read as a list.
     *
     * getWebConfig() answers null for a setting whose row is not there -- a fresh or partially configured install -- and `foreach (null)`
     * raises E_WARNING, which the framework's error handler turns into an ErrorException: a 500 on whatever page or answer asked. That
     * state is not hypothetical. getDefaultLanguage() has carried a guard against it since the same shape broke every translate() call,
     * and the reads that walk a setting without one have answered 500 to a guest ever since. One named reader instead of a ternary at
     * each site, so a missing row is a shorter list and never an error.
     *
     * `array` is the only list shape getWebConfig() produces: shapeWebConfigValue() decodes JSON associatively, and anything it cannot
     * decode comes back as the raw string, which is no list.
     */
    function webConfigList(string $name): array
    {
        $value = getWebConfig(name: $name);

        return is_array($value) ? $value : [];
    }
}

if (!function_exists('loginConfigList')) {
    /**
     * A login setting read as a list, for the same reason {@see webConfigList()} exists and from the other table.
     *
     * getLoginConfig() answers null for a key whose `login_setups` row is not there, and the one reader that walks such a key --
     * the configuration answer the customer app starts from -- raised E_WARNING on it, which the framework's error handler turns
     * into an ErrorException: a 500 on the first request an installation that has not saved its login setup yet ever serves.
     *
     * `array` is the only list shape getLoginConfig() produces: it json_decodes associatively, and a value it cannot decode comes
     * back as null, which is no list either.
     */
    function loginConfigList(string $key): array
    {
        $value = getLoginConfig(key: $key);

        return is_array($value) ? $value : [];
    }
}

if (!function_exists('settingRowList')) {
    /**
     * A business setting ROW read as a list, for the screens that are handed the row itself rather than the accessor's answer.
     *
     * {@see webConfigList()} serves every reader that goes through getWebConfig(). The screens that REWRITE a list setting
     * cannot use it: they take the row from the repository, build the new list out of the old one and write it back, so each
     * decodes `value` for itself. Every one of them walked that decode with nothing asking what it gave, and `getFirstWhere()`
     * answers null for a row an install has not saved yet, so one screen answered 500 twice over -- once for the row that is
     * not there, once for a `value` that is not JSON. A row holding `''` or a word decodes to null or to a string, and
     * neither is a list.
     *
     * What the MEMBERS hold is left to the caller on purpose: `language`, `social_login` and `company_reliability` keep a row
     * each, `pnc_language` keeps bare language codes, and a reader that filtered on the members would empty that one.
     */
    function settingRowList(object|array|null $row, string $key = 'value'): array
    {
        if (is_object($row) && !$row instanceof ArrayAccess) {
            $row = get_object_vars($row);
        }

        $decoded = json_decode((string) ($row[$key] ?? ''), true);

        return is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('getInHouseShopConfig')) {
    function getInHouseShopConfig($key = null): string|object|array|null
    {
        $shopConfig = Cache::remember(CACHE_IN_HOUSE_SHOP_TABLE, CACHE_FOR_3_HOURS, function () {
            $shop = Shop::where('author_type', 'admin')->first();
            if (!$shop) {
                $shop = Helpers::createDefaultShop();
            }
            return $shop;
        });
        if (isset($key)) {
            return $shopConfig[$key] ?? null;
        }
        return $shopConfig;
    }
}


if (!function_exists('clearWebConfigCacheKeys')) {
    function clearWebConfigCacheKeys(): bool
    {
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
        cacheRemoveByType(type: 'business_settings');
        return true;
    }

    /**
     * The display shape of one stored setting: an image name becomes a storage link, a JSON value becomes an array, and anything else
     * is returned as it was stored. It writes to no cache -- it was called `setWebConfigCache` until round 19, which is what kept a
     * dead branch of `getWebConfig()` looking live.
     */
    function shapeWebConfigValue($name, $data)
    {
        $arrayOfCompaniesValue = ['company_web_logo', 'company_web_logo_png', 'company_mobile_logo', 'company_footer_logo', 'company_fav_icon', 'loader_gif', 'blog_feature_download_app_icon', 'blog_feature_download_app_background', 'auction_home_bg_image'];
        $arrayOfBanner = ['shop_banner', 'offer_banner', 'bottom_banner'];
        $mergeArray = array_merge($arrayOfCompaniesValue, $arrayOfBanner);

        $config = json_decode($data['value'], true);
        if (in_array($name, $mergeArray)) {
            $folderName = in_array($name, $arrayOfCompaniesValue) ? 'company' : 'shop';
            $value = isset($config['image_name']) ? $config : ['image_name' => $data['value'], 'storage' => 'public'];
            $config = storageLink($folderName, $value['image_name'], $value['storage']);
        }

        // The two settings whose value is a list of cards, each card carrying its own image. They were two identical
        // branches until round 24, each walking `$config` with nothing asking what json_decode had given it -- and a row
        // holding '' is what every install has, because the installer writes one. The raise was INSIDE this accessor, so the
        // `?? []` and `!= null` the home page, the product page, the order summary and the app's configuration answer each
        // wrote around their own call never ran.
        $cardFolders = [
            'company_reliability' => 'company-reliability',
            'auction_commitments' => 'auction-commitments',
        ];

        if (isset($cardFolders[$name])) {
            $cards = [];

            foreach ((is_array($config) ? $config : []) as $card) {
                if (!is_array($card)) {
                    continue;
                }

                $image = isset($card['image']) && is_array($card['image'])
                    ? $card['image']
                    : ['image_name' => '', 'storage' => 'public'];
                $card['image_full_url'] = storageLink($cardFolders[$name], $image['image_name'], $image['storage']);
                $cards[] = $card;
            }

            return $cards;
        }

        if (is_null($config)) {
            $config = $data['value'];
        }
        return $config;
    }
}

if (!function_exists('storageDataProcessing')) {
    function storageDataProcessing($name, $value)
    {
        $arrayOfCompaniesValue = ['company_web_logo', 'company_mobile_logo', 'company_footer_logo', 'company_fav_icon', 'loader_gif'];
        if (in_array($name, $arrayOfCompaniesValue)) {
            if (!is_array($value)) {
                return storageLink('company', $value, 'public');
            } else {
                return storageLink('company', $value['image_name'], $value['storage']);
            }
        } else {
            return $value;
        }
    }
}

if (!function_exists('imagePathProcessing')) {
    function imagePathProcessing($imageData, $path): array|string|null
    {
        if ($imageData) {
            $imageData = is_string($imageData) ? $imageData : (array)$imageData;
            $imageArray = [
                'image_name' => is_array($imageData) ? $imageData['image_name'] : $imageData,
                'storage' => $imageData['storage'] ?? 'public',
            ];
            return storageLink($path, $imageArray['image_name'], $imageArray['storage']);
        }
        return null;
    }
}

if (!function_exists('storageLink')) {
    function storageLink($path, $data, $type): string|array
    {
        if ($type == 's3' && config('filesystems.disks.default') == 's3') {
            $fullPath = ltrim($path . '/' . $data, '/');
            if (fileCheck(disk: 's3', path: $fullPath) && !empty($data)) {
                return [
                    'key' => $data,
                    'path' => Storage::disk('s3')->url($fullPath),
                    'status' => 200,
                ];
            }
        } else {
            if (fileCheck(disk: 'public', path: $path . '/' . $data) && !empty($data)) {
                $resultPath = asset('storage/app/public/' . $path . '/' . $data);
                if (DOMAIN_POINTED_DIRECTORY == 'public') {
                    $resultPath = asset('storage/' . $path . '/' . $data);
                }

                return [
                    'key' => $data,
                    'path' => $resultPath,
                    'status' => 200,
                ];
            }
        }
        return [
            'key' => $data,
            'path' => null,
            'status' => 404,
        ];
    }
}


if (!function_exists('storageLinkForGallery')) {
    function storageLinkForGallery($path, $type): string|null
    {
        if ($type == 's3' && config('filesystems.disks.default') == 's3') {
            $fullPath = ltrim($path, '/');
            if (fileCheck(disk: 's3', path: $fullPath)) {
                return Storage::disk('s3')->url($fullPath);
            }
        } else {
            if (fileCheck(disk: 'public', path: $path)) {
                if (DOMAIN_POINTED_DIRECTORY == 'public') {
                    $result = str_replace('storage/app/public', 'storage', 'storage/app/public/' . $path);
                } else {
                    $result = 'storage/app/public/' . $path;
                }
                return asset($result);
            }
        }
        return null;
    }
}



if (!function_exists('fileCheck')) {
    function fileCheck($disk, $path): bool
    {
        if ($disk == 'public') {
            return Storage::disk($disk)->exists($path);
        }

        try {
            $cacheKey = "cache_all_files_for_{$disk}_storage";
            $allFiles = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($disk) {
                return Storage::disk($disk)->allFiles();
            });
            return in_array($path, $allFiles, true);
        } catch (Exception $exception) {
            return Storage::disk($disk)->exists($path);
        }
    }
}

if (!function_exists('getLoginConfig')) {
    function getLoginConfig($key): string|object|array|null
    {
        $config = null;
        $settings = Cache::remember(CACHE_LOGIN_SETUP_TABLE, CACHE_FOR_3_HOURS, function () {
            return LoginSetup::all();
        });
        $data = $settings?->firstWhere('key', $key);
        return isset($data) ? json_decode($data['value'], true) : $config;
    }
}

if (!function_exists('getActiveAIProviderConfigCache')) {
    function getActiveAIProviderConfigCache()
    {
        return Cache::remember('active_ai_provider', 60, function () {
            return \Modules\AI\app\Models\AISetting::where('status', 1)
                ->whereNotNull('api_key')
                ->where('api_key', '!=', '')
                ->first();
        });
    }
}

if (!function_exists('getCustomerFromQuery')) {
    function getCustomerFromQuery()
    {
        static $customer = null;

        if ($customer !== null) {
            return $customer;
        }

        if (auth('customer')->check()) {
            $customer = User::find(auth('customer')->id());
        }

        return $customer;
    }
}

if (!function_exists('getFCMTopicListToSubscribe')) {
    /**
     * The topics a browser is subscribed to: the marketing and the maintenance one, and the restock topics of whoever is signed in.
     *
     * While storefronts are on, the marketing one is that of the shop this page is served from and no other (I1-04): the platform-wide
     * `sixvalley` is then what the default shop's old app builds hold, a browser that already holds it is taken off it, and a page of no
     * shop, such as a panel's, names none. While marketing needs consent, it is on the list only for a person who may be sent it. Which of
     * these topics a browser may hold is one rule, asked here and where it joins ({@see BrowserPushTopics}); the names are built by
     * StorefrontPushTopics, so that the publisher and the subscriber build one name in one place: a mismatch between them is silent, which
     * is the worst kind.
     */
    function getFCMTopicListToSubscribe(): array
    {
        $topics = ['sixvalley', 'maintenance_mode_start_user_app'];
        $browser = app(BrowserPushTopics::class);
        $ofThisShop = $browser->ofTheShopBeingServed();

        return array_values(array_filter(
            array_unique(array_merge(
                (session('customer_fcm_topic') ?? []),
                $topics,
                $ofThisShop === null ? [] : [$ofThisShop],
            )),
            $browser->mayHold(...),
        ));
    }
}

if (!function_exists('requestString')) {
    /**
     * What the visitor typed, in a form that is safe to echo back into the field they typed it in.
     *
     * Filter forms repopulate themselves with `{{ request('x') }}`. Blade compiles that to e(), e()
     * calls htmlspecialchars(), and htmlspecialchars() rejects an array — so `?searchValue[]=x`
     * took the page down at the VIEW even where the controller had already refused the value. The
     * guard has to be on what the page prints, not only on what the query uses.
     *
     * Anything that is not a string was not typed into that box, so the box comes back empty.
     */
    function requestString(string $key, string $default = ''): string
    {
        $value = request($key, $default);

        return is_string($value) ? $value : $default;
    }
}

if (!function_exists('searchTerms')) {
    /**
     * The words a search box was filled with, or none at all.
     *
     * Every seller-API listing splits its search on spaces and ANDs the parts together, and each one
     * did it straight off the request: `explode(' ', $request['search'])`. A caller sending
     * `?search[]=x` — which any client can — handed explode() an array, and explode's $string
     * parameter is typed, so the vendor app's product, refund, coupon and seller listings answered a
     * malformed search with a 500 instead of a result set.
     *
     * A search nobody can spell is simply not applied: the caller gets the unfiltered list, which is
     * what an empty search box already returns. Blank words are dropped too, so "  paracetamol  "
     * does not become three conditions, one of which matches everything.
     *
     * @return array<int, string>
     */
    function searchTerms(mixed $value): array
    {
        if (!is_string($value)) {
            return [];
        }

        return array_values(array_filter(explode(' ', trim($value)), 'strlen'));
    }
}

if (!function_exists('checkDateFormatInMDY')) {
    function checkDateFormatInMDY($date): bool
    {
        try {
            Carbon::createFromFormat('m/d/Y', trim($date))->startOfDay();
            return true;
        } catch (Exception $e) {
        }
        return false;
    }
}

if (!function_exists('checkDateFormatInMDYAndTime')) {
    function checkDateFormatInMDYAndTime($dateTime): bool
    {
        try {
            Carbon::createFromFormat('m/d/Y h:i:s A', $dateTime);
            return true;
        } catch (Exception $e) {
        }
        return false;
    }
}

if (!function_exists('checkTimeFormatInRequestTime')) {
    function checkTimeFormatInRequestTime($time): bool
    {
        try {
            Carbon::createFromFormat('h:i:s A', $time);
            return true;
        } catch (Exception $e) {
        }
        return false;
    }
}


if (!function_exists('getColorNameByCode')) {
    function getColorNameByCode($code)
    {
        $settings = Cache::remember(CACHE_FOR_ALL_COLOR_LIST, CACHE_FOR_3_HOURS, function () {
            return Color::all();
        });
        $data = $settings?->firstWhere('code', $code);
        return isset($data) ? $data->name : $data;
    }
}

if (!function_exists('checkServerUploadMaxFileSizeInMB')) {
    function checkServerUploadMaxFileSizeInMB(int|null $maxLimit = 25): int
    {
        $size = ini_get('upload_max_filesize');
        $unit = strtoupper(substr($size, -1));
        $num = (int)$size;

        $uploadMaxFileSizeInKB = match (true) {
            $unit === 'G' => $num * 1024 * 1024,
            $unit === 'M' => $num * 1024,
            $unit === 'K' => $num,
            is_numeric($unit) => ceil($num / 1024), // handles "1000"
            default => 2048,
        };

        $maximumUploadSize = max($uploadMaxFileSizeInKB, 2048);
        return min($maximumUploadSize, $maxLimit * 1024);
    }
}


if (!function_exists('getStoreTempResponse')) {
    function getStoreTempResponse($response): void
    {
        $folder = base_path('storage/app/temp-note');
        $counterFile = $folder . '/temp-note-counter.txt';

        is_dir($folder) || mkdir($folder, 0755, true);

        $serial = (int)@file_get_contents($counterFile) + 1;
        file_put_contents($counterFile, $serial);

        $data = "<?php return " . var_export($response, true) . ";";
        file_put_contents("$folder/temp-note-$serial.php", $data);
    }
}

if (!function_exists('getDemoModeFormButton')) {
    function getDemoModeFormButton($type = ''): string
    {
        $result = '';
        if ($type == 'class') {
            $result = config('app.mode') != 'demo' ? '' : 'call-demo-alert';
        } elseif ($type == 'button') {
            $result = config('app.mode') != 'demo' ? 'submit' : 'button';
        }
        return $result;
    }
}

if (!function_exists('showDemoModeInputValue')) {
    function showDemoModeInputValue($value = null): string|null
    {
        return config('app.mode') != 'demo' ? $value : '';
    }
}

if (!function_exists('cacheGroupRemoveByType')) {
    function cacheGroupRemoveByType(string $key): void
    {
        $cacheKeys = Cache::get($key, []);
        foreach ($cacheKeys as $cacheKey) {
            Cache::forget($cacheKey);
        }
        Cache::forget($key);
    }
}

if (!function_exists('storefrontCacheKey')) {
    /**
     * The key a cache entry built from the storefront's own products is written under. It is the key itself for the Saudi storefront and
     * while storefronts are off, so nothing that exists today moves. A request bound to no storefront has a key of its own while they are on.
     */
    function storefrontCacheKey(string $key): string
    {
        return StorefrontCatalog::cacheKey($key);
    }
}

if (!function_exists('rememberInTheLanguageRead')) {
    /**
     * `Cache::remember()` for a list whose models carry their names in the language they were read in: one entry holds a list per language, so a
     * visitor is never handed the names of the one before him, and forgetting the key forgets every language.
     *
     * One visitor fills it and the others wait for that copy: at the moment a list of a large catalogue ran out, every page then open read it again.
     */
    function rememberInTheLanguageRead(string $key, DateTimeInterface|int $keptFor, Closure $read): mixed
    {
        $language = getDefaultLanguage();
        $kept = static function () use ($key): array {
            $lists = Cache::get($key);

            return is_array($lists) ? $lists : [];
        };

        if (isset(($lists = $kept())[$language])) {
            return $lists[$language];
        }

        $turn = Cache::lock('filling|' . $key . '|' . $language, 60);
        try {
            $turn->block(15);
        } catch (LockTimeoutException) {
            return $read();
        }

        try {
            $lists = $kept();
            if (!isset($lists[$language])) {
                $lists[$language] = $read();
                Cache::put($key, $lists, $keptFor);
            }

            return $lists[$language];
        } finally {
            $turn->release();
        }
    }
}

if (!function_exists('businessPageUrl')) {
    /** The link to a business page. A visitor of a storefront other than the default one is sent to that storefront's own page, which carries its own text. */
    function businessPageUrl(string $slug): string
    {
        return app(StorefrontLegalPages::class)->pageUrl(slug: $slug);
    }
}

if (!function_exists('cacheForgetInEveryStorefront')) {
    function cacheForgetInEveryStorefront(string $key): void
    {
        foreach (StorefrontCatalog::cacheKeysForEveryStorefront($key) as $storefrontKey) {
            Cache::forget($storefrontKey);
        }
    }
}

if (!function_exists('cacheRemoveByType')) {
    function cacheRemoveByType(string $type): void
    {
        if ($type == 'business_settings') {
            Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
            Cache::forget(CACHE_FOR_IN_HOUSE_SHIPPING_TYPE);
            cacheForgetInEveryStorefront(key: CACHE_FOR_ANALYTIC_SCRIPT_ACTIVE_LIST);
            cacheRemoveByType(type: 'products');
        } else if ($type == 'business_pages') {
            Cache::forget(CACHE_FOR_BUSINESS_PAGES_LIST);
            app(StorefrontLegalPages::class)->forgetStorefrontLists();
        } else if ($type == 'banners') {
            cacheGroupRemoveByType(key: CACHE_BANNER_ALL_CACHE_KEYS);

            cacheForgetInEveryStorefront(key: CACHE_BANNER_TABLE);
        } else if ($type == 'currencies') {
            // Both readers, because the currency list is cached twice and the two keys answer different clients:
            // CACHE_FOR_CURRENCY_TABLE is the `currency_list` the apps are handed by ConfigController, and
            // 'active_currency_list' is the picker in the website header. An exchange rate is money, so neither may
            // outlive the write by the three hours and the hour their TTLs allow. Every currency writer clears both
            // through here -- the model's own saved/deleted hooks for a save, CurrencyRepository for the admin
            // panel's mass updates, which raise no model event at all.
            Cache::forget(CACHE_FOR_CURRENCY_TABLE);
            Cache::forget('active_currency_list');
            app(CurrenciesReadForAMarket::class)->forget();
            app(StorefrontCurrency::class)->forgetTheCurrencies();
        } else if ($type == 'categories') {
            cacheForgetInEveryStorefront(key: CACHE_MAIN_CATEGORIES_LIST);
            Cache::forget(FIND_WHAT_YOU_NEED_CATEGORIES_LIST);
            cacheForgetInEveryStorefront(key: CACHE_HOME_CATEGORIES_LIST);
            foreach ((array) Cache::get(CACHE_HOME_CATEGORIES_API_LIST, []) as $homeCategoriesKey) {
                Cache::forget($homeCategoriesKey);
            }
            Cache::forget(CACHE_HOME_CATEGORIES_API_LIST);

            foreach (Cache::get(CACHE_CONTAINER_FOR_LANGUAGE_WISE_CACHE_KEYS, []) as $key) {
                Cache::forget($key);
            }
        } else if ($type == 'flash_deals') {
            cacheGroupRemoveByType(key: CACHE_FLASH_DEAL_KEYS);
        } else if ($type == 'help_topics') {
            Cache::forget(CACHE_HELP_TOPICS_TABLE);
        } else if ($type == 'login_setups') {
            Cache::forget(CACHE_LOGIN_SETUP_TABLE);
        } else if ($type == 'tags') {
            Cache::forget(CACHE_TAGS_TABLE);
        } else if ($type == 'products' || $type == 'brands') {
            cacheRemoveByType(type: 'categories');
            cacheRemoveByType(type: 'flash_deals');
            cacheRemoveByType(type: 'shops');
            cacheRemoveByType(type: 'order_details');

            cacheForgetInEveryStorefront(key: CACHE_FOR_MOST_DEMANDED_PRODUCT_ITEM);
            cacheForgetInEveryStorefront(key: CACHE_FOR_BEST_SELLING_PRODUCT_ITEM);
            cacheForgetInEveryStorefront(key: CACHE_FOR_FEATURED_PRODUCTS_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_MOST_SEARCHING_PRODUCTS_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_ALL_PRODUCTS_COLOR_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_PRODUCTS_MAX_UNIT_PRICE);
            cacheForgetInEveryStorefront(key: CACHE_FOR_PRODUCTS_MIN_UNIT_PRICE);
            Cache::forget(CACHE_FOR_ALL_PRODUCTS_REVIEW_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_RANDOM_SINGLE_PRODUCT);
            cacheForgetInEveryStorefront(key: CACHE_FOR_HOME_PAGE_JUST_FOR_YOU_PRODUCT_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_HOME_PAGE_LATEST_PRODUCT_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_HOME_PAGE_TOP_RATED_PRODUCT_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_HOME_PAGE_BEST_SELL_PRODUCT_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_CLEARANCE_SALE_PRODUCTS_COUNT);
            Cache::forget(CACHE_FOR_VENDOR_ALL_PRODUCT_LIST);
            Cache::forget(CACHE_FOR_IN_HOUSE_ALL_PRODUCT_LIST);
            Cache::forget(CACHE_FOR_ADMIN_SIDEBAR_ALL_PRODUCT_LIST);

            // Brands
            cacheForgetInEveryStorefront(key: CACHE_PRIORITY_WISE_BRANDS_LIST);
            Cache::forget(CACHE_ACTIVE_BRANDS_WITH_COUNTING_AND_PRIORITY);
            Cache::forget(CACHE_CONTAINER_FOR_LANGUAGE_WISE_CACHE_KEYS);

            cacheGroupRemoveByType(key: CACHE_FOR_FEATURED_DEAL_PRODUCTS_LIST);

            Cache::forget(CACHE_FOR_VENDOR_WISE_PRODUCTS_COUNT);

            cacheForgetInEveryStorefront(key: CACHE_PROVIDER_PUBLISHING_HOUSES_LIST);
            cacheForgetInEveryStorefront(key: CACHE_PROVIDER_PUBLISHING_HOUSES_COUNT);
        } else if ($type == 'shipping_types') {
            Cache::forget(CACHE_FOR_IN_HOUSE_SHIPPING_TYPE);
        } else if ($type == 'sellers' || $type == 'shops') {
            cacheForgetInEveryStorefront(key: CACHE_FOR_IN_HOUSE_ALL_PRODUCTS);
            cacheForgetInEveryStorefront(key: CACHE_FOR_HOME_PAGE_TOP_VENDORS_LIST);
            cacheForgetInEveryStorefront(key: CACHE_FOR_HOME_PAGE_MORE_VENDORS_LIST);
            cacheForgetInEveryStorefront(key: CACHE_SHOP_TABLE);
            cacheRemoveByType(type: 'flash_deals');
        } else if ($type == 'reviews') {
            cacheRemoveByType(type: 'products');
        } else if ($type == 'order_details') {
            Cache::forget(CACHE_ORDER_DETAILS_TABLE);
        } else if ($type == 'analytic_script') {
            cacheForgetInEveryStorefront(key: CACHE_FOR_ANALYTIC_SCRIPT_ACTIVE_LIST);
        } else if ($type == 'robots_meta_contents') {
            Cache::forget(CACHE_ROBOTS_META_CONTENT_TABLE);
        } else if ($type == 'file_manager') {
            Cache::forget('cache_for_recent_file_list_public');
            Cache::forget('cache_for_recent_file_list_s3');
        } else if ($type == 'in_house_shop') {
            Cache::forget(IN_HOUSE_SHOP_TEMPORARY_CLOSE_STATUS);
            Cache::forget(CACHE_IN_HOUSE_SHOP_TABLE);
        }


        if ($type == 'products' || $type == 'carts') {
            cacheGroupRemoveByType(key: CACHE_CART_LIST_ALL_USER_CACHE_KEYS);
        }

        if ($type == 'auction_products') {
            cacheGroupRemoveByType(key: CACHE_HOME_PAGE_AUCTION_PRODUCTS_LIST);
            Cache::forget(CACHE_FOR_AUCTION_MAX_STARTING_PRICE);
            Cache::forget(CACHE_FOR_AUCTION_MIN_STARTING_PRICE);
            Cache::forget(CACHE_FOR_AUCTION_MAX_INCREMENT_AMOUNT);
            Cache::forget(CACHE_FOR_AUCTION_MIN_INCREMENT_AMOUNT);
            Cache::forget(CACHE_FOR_AUCTION_MAX_DECREMENT_AMOUNT);
            Cache::forget(CACHE_FOR_AUCTION_START_TIME_RANGE);
            Cache::forget(CACHE_FOR_AUCTION_END_TIME_RANGE);
            cacheRemoveByType(type: 'categories');

            if (auth('seller')->check()) {
                $vendorId = auth('seller')->id();
                Cache::forget("auction_vendor_has_products_{$vendorId}");
            }
        }
    }
}

