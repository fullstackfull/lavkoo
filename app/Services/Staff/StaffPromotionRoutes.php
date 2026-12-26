<?php

namespace App\Services\Staff;

use App\Http\Controllers\Admin\Promotion\BannerController;
use App\Http\Controllers\Admin\Promotion\ClearanceSaleController;
use App\Http\Controllers\Admin\Promotion\ClearanceSalePrioritySetupController;
use App\Http\Controllers\Admin\Promotion\ClearanceSaleVendorOfferController;
use App\Http\Controllers\Admin\Promotion\DealOfTheDayController;
use App\Http\Controllers\Admin\Promotion\FeaturedDealController;
use App\Http\Controllers\Admin\Promotion\FlashDealController;
use App\Http\Controllers\Admin\Promotion\MostDemandedController;
use App\Http\Controllers\Admin\Commerce\CollectionController;
use App\Http\Controllers\Admin\Settings\AppBuilderController;
use App\Http\Controllers\Admin\Settings\InhouseShopController;
use App\Http\Controllers\Admin\Settings\PrioritySetupController;
use App\Http\Controllers\Admin\Settings\SeoHealthController;
use App\Http\Controllers\Admin\Settings\SeoTranslationController;
use App\Http\Controllers\Admin\Settings\SiteMapController;
use App\Http\Controllers\Admin\Settings\ThemeBuilderController;
use App\Http\Controllers\Admin\Settings\ThemeManagementController;
use App\Http\Controllers\Admin\Settings\ThemeSettingsController;
use App\Http\Controllers\Admin\Settings\ThemeStudioController;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The promotion and storefront-content screens of the admin panel that a staff country scope covers (GCC-14c, slice 4), and what each of
 * their actions names or lists: the flash deals, the featured deals, the deal of the day, the clearance sale, the most-demanded entries,
 * the banners, the in-house shop page, the theme library, the theme builder, the global styles, the App Builder, the two SEO screens, the
 * site map and the collection preview.
 *
 * Every action of these controllers has a rule: a list of parts, as the order screens' rules are. The middleware of the controllers
 * (`ScopePromotionsToStaffCountries`) reads it for an employee who is restricted to some countries, and a route without a rule is REFUSED to
 * that employee instead of being let through. A test walks the route table and fails for an action that has none.
 *
 * What a part can say:
 *
 *   none                     the action names no row of a market and lists none: a setting, a blank form, a screen that redirects
 *   list                     it returns products, or rows that belong to a product (a list, a counter, a picker, a search): the product scope
 *                            and `StaffCountryProductRowScope` narrow them
 *   list:orders              it also counts or lists ORDERS, which are a different subject and are narrowed through their lines' products
 *                            (`StaffCountryScope::SUBJECT_ORDERS`), the way the order screens narrow them
 *   list:promotions          it lists banners or deals, which are narrowed by the markets they are mapped to
 *                            (`StaffCountryScope::SUBJECT_PROMOTIONS`): one that runs in none of the employee's markets is not listed
 *   product.route:{n}        one product id in the path
 *   product.input:{n}        one product id in the request (`{n}?` when the form may leave it out)
 *   product.inputs:{n}       a list of product ids in the request: all of them must be in scope, or none is touched
 *   deal_of_the_day.input:{n}, most_demanded.input:{n}
 *                            one row id of a table that belongs to a product, in the request: the product the row names must be in scope
 *   most_demanded.route:{n}  the same, in the path
 *   banner.route:{n}, banner.input:{n}, flash_deal.route:{n}, flash_deal.input:{n}
 *                            one banner or one deal (a featured deal is a row of the same table) that the action CHANGES: every market it
 *                            runs in must be one the employee holds. A promotion belongs to a set of markets, kept in the one mapping table
 *                            (a:234), and one that names none runs in all of them, so it needs an employee who holds them all
 *   clearance_sale.route:{n}, clearance_sale.input:{n}, clearance_sale_of_shop.input:{n}
 *                            one shop's clearance sale that the action changes, by its own id or by the id of its shop: judged like a deal
 *   in_house_clearance_sale  the in-house shop's own clearance sale, which the request does not name because there is one: judged like a deal,
 *                            and while it has not been set up like one that names no market, because that is what the first save makes
 *   every_market             a setting all the promotions share -- the order a deal shows its products in, whether the home page shows the
 *                            shops' clearance sales: it changes every market at once, so it needs an employee who holds them all
 *   shown_flash_deal.route:{n}
 *                            one deal the action does not change but puts products into: it is enough that it runs in ONE market of the
 *                            employee's, because the products are judged on their own and a central deal is filled by every market's staff
 *   banner_form              the product a banner form posts, which is a product only when `resource_type` says `product`
 *   link_form                the product a composed link points at, which is a product only when `kind` says `product`
 *   seo_entity:{t},{i}       the polymorphic row an SEO screen is about: the id in `{i}` is a PRODUCT id only when `{t}` says `product`
 *   theme_version.input:{n}, theme_section.input:{n}, theme_block.input:{n}, theme_asset.input:{n}
 *                            a theme version, section, block or asset in the request: the MARKET of the theme it belongs to must be one the
 *                            employee holds. A theme has ONE market, in a column of its own (`themes.storefront_country`, F-01), so unlike
 *                            a promotion it is judged by that; a theme that names none is the default storefront's
 *   unavailable              it reads or writes a platform-wide artefact that no market owns a part of (the site-map files): a restricted
 *                            employee is answered like for something that does not exist, rather than being shown or allowed to overwrite
 *                            every market's at once
 *
 * What is NOT narrowed, and why: the most-demanded section and the lists the general priority screen orders (brands, categories, shops,
 * products) are platform rows that no market owns a part of and that are no promotion, so they are judged by the module permission alone.
 * While no promotion can name a market -- storefronts are off, or their mapping has not been migrated -- a banner, a deal, a clearance sale
 * and the settings they share are such rows too, and are judged exactly as they were.
 *
 * Something out of the employee's countries is answered like something that does not exist (a 404), for an id of the path, of the request and
 * of a list, so that belonging to a country is not something an employee can find out by asking.
 */
final class StaffPromotionRoutes
{
    /** @var array<class-string, array<string, list<string>>> */
    private const RULES = [
        FlashDealController::class => [
            'index' => ['list', 'list:promotions'],
            // A new deal runs in markets the form names or, for a restricted employee who names none, in their own: the controller asks
            // `FlashDealMarkets` for both, and refuses an employee who has no market to run one in.
            'getAddView' => ['none'],
            'add' => ['none'],
            'getUpdateView' => ['flash_deal.route:id'],
            'update' => ['flash_deal.route:id'],
            'updateStatus' => ['flash_deal.input:id'],
            'getAddProductView' => ['shown_flash_deal.route:deal_id', 'list'],
            'addProduct' => ['shown_flash_deal.route:deal_id', 'product.inputs:product_id'],
            // `delete` removes a PRODUCT from the deals, not a deal: the id it carries is a product id, which is why it reads as
            // `product.input` and not as a row of its own.
            'delete' => ['product.input:id'],
            'search' => ['list'],
        ],
        // A featured deal is a row of the same table as a flash deal, so its screens are judged by the same markets. They write no product
        // and show only how many a deal holds.
        FeaturedDealController::class => [
            'index' => ['list', 'list:promotions'],
            'getAddView' => ['none'],
            'getUpdateView' => ['flash_deal.route:id'],
            'update' => ['flash_deal.input:id'],
            'updateStatus' => ['flash_deal.input:id'],
        ],
        DealOfTheDayController::class => [
            'index' => ['list'],
            'add' => ['product.input:product_id'],
            // Both ends of an edit: the deal row the employee is changing must name a product of theirs, and so must the product they
            // are changing it to. Either one alone would let a restricted employee move a foreign product in, or a product of theirs out.
            'getUpdateView' => ['deal_of_the_day.route:id'],
            'update' => ['deal_of_the_day.route:id', 'product.input:product_id'],
            'updateStatus' => ['deal_of_the_day.input:id'],
            'delete' => ['deal_of_the_day.input:id'],
        ],
        MostDemandedController::class => [
            // The screens of this controller were retired with the fashion theme and redirect to the dashboard; the writes still work and
            // still name a product, so they are judged by it. `index` has no route of its own -- the list path reaches `getListView` -- so
            // it has no rule: a rule for an action nothing reaches fails the guard that keeps the two in step.
            'getListView' => ['none'],
            'add' => ['product.input:product_id'],
            'getUpdateView' => ['most_demanded.route:id'],
            'update' => ['most_demanded.route:id', 'product.input:product_id'],
            'updateStatus' => ['most_demanded.input:id'],
            'delete' => ['most_demanded.input:id'],
        ],
        ClearanceSaleController::class => [
            'index' => ['list'],
            'updateStatus' => ['in_house_clearance_sale'],
            'updateClearanceConfig' => ['in_house_clearance_sale'],
            'updateClearanceSeoConfig' => ['in_house_clearance_sale'],
            'getSearchedProductsView' => ['list'],
            'getMultipleProductDetailsView' => ['list'],
            'addClearanceProduct' => ['product.inputs:productIds'],
            'updateDiscountAmount' => ['product.input:product_id'],
            'updateProductStatus' => ['product.input:product_id'],
            'deleteClearanceProduct' => ['product.route:product_id'],
            // Every admin clearance offer at once. The action names no id at all, so the rule cannot check one: what keeps it inside the
            // employee's countries is `StaffCountryProductRowScope` on the offers, which is why it reads as a list and not as `none`.
            'deleteClearanceAllProduct' => ['list'],
        ],
        // The sales of the shops and which of them the home page shows. The lists are narrowed by `ClearanceSaleMarkets`, not by a scope of
        // the model, whose rows the storefront keeps in one shared cache.
        ClearanceSaleVendorOfferController::class => [
            'index' => ['list'],
            'getSearchedVendorsView' => ['list'],
            'addClearanceVendorProduct' => ['clearance_sale_of_shop.input:shopId'],
            'updateVendorStatus' => ['clearance_sale.input:id'],
            'updateVendorOfferStatus' => ['every_market'],
            'deleteVendorOffer' => ['clearance_sale.route:id'],
        ],
        ClearanceSalePrioritySetupController::class => [
            'index' => ['every_market'],
            'updateConfig' => ['every_market'],
        ],
        // The box on the pages of the flash and the featured deals posts here; the screen of its own orders brands, categories, shops and
        // products, asks for the permission of the business settings and belongs to no market.
        PrioritySetupController::class => [
            'index' => ['none'],
            'update' => ['none'],
            'updateByType' => ['every_market'],
        ],
        BannerController::class => [
            'index' => ['list', 'list:promotions'],
            'getPlacementGuide' => ['none'],
            'getThemeLayoutView' => ['list:promotions'],
            // The markets of a new banner are the form's or the employee's own, as a new deal's are (`BannerMarkets`).
            'add' => ['banner_form'],
            'getUpdateView' => ['banner.route:id', 'list'],
            'update' => ['banner.route:id', 'banner_form'],
            'updateStatus' => ['banner.input:id'],
            'delete' => ['banner.input:id'],
        ],
        // The theme page beside the builder: starting, deleting, publishing, scheduling, restoring, exporting, copying and
        // the asset shelf. A theme belongs to a storefront (`themes.storefront_country`, F-01), so every action that names one is judged by
        // the theme's own market -- and the EXPORT with them, because a version file holds another market's whole shop front (G-10).
        //
        // The screen already refuses a theme of another market by itself (`ThemePermissionService::mayWorkOnTheThemeOf`, F-15). This puts it
        // in the registry as well, which buys two things that guard did not: an action ADDED to this controller is refused until somebody
        // gives it a rule, and the export is inside the one middleware G-10 asks every export to be inside.
        ThemeManagementController::class => [
            // The library itself, narrowed by the storefront selector (`ThemeStorefrontSelection`), which offers a restricted employee only
            // the markets they hold.
            'index' => ['none'],
            // Starting and importing work on the SELECTED storefront, which is already one of the employee's.
            'store' => ['none'],
            'importTheme' => ['none'],
            'importPreset' => ['none'],
            // A static example file of the import format, which names no market and holds nobody's shop.
            'downloadExample' => ['none'],
            'activate' => ['theme.input:id'],
            'returnToTheShared' => ['theme.input:id'],
            'delete' => ['theme.input:id'],
            'uploadAsset' => ['theme.input:theme_id'],
            'deleteAsset' => ['theme_asset.input:id'],
            'publishVersion' => ['theme_version.input:version_id'],
            'scheduleVersion' => ['theme_version.input:version_id'],
            'duplicateVersion' => ['theme_version.input:version_id'],
            'restoreVersion' => ['theme_version.input:version_id'],
            'exportVersion' => ['theme_version.input:version_id'],
            // A copy names BOTH markets, and only the SOURCE is a row: the destination is a market code, which the screen itself refuses
            // with `ThemeStorefrontSelection::mayReach()` before it copies anything.
            'copyToMarket' => ['theme_version.input:version_id'],
        ],
        ThemeBuilderController::class => [
            // A theme belongs to a storefront (F-01), so the builder is judged by the market of the theme the version, section, block or
            // asset in hand belongs to -- not by the products it can pick, which the product scope narrows on top of that.
            'index' => ['theme_version.input:version?'],
            'resources' => ['list'],
            'resourceLabels' => ['list'],
            'sectionSchema' => ['theme_section.input:section_id?'],
            'components' => ['theme_version.input:version'],
            'addSection' => ['theme_version.input:version_id'],
            'updateSection' => ['theme_section.input:section_id'],
            'reorderSections' => ['theme_version.input:version_id'],
            'toggleSection' => ['theme_section.input:section_id'],
            'duplicateSection' => ['theme_section.input:section_id'],
            'deleteSection' => ['theme_section.input:section_id'],
            'updateDeliveryRules' => ['theme_section.input:section_id'],
            'blockSchema' => ['theme_block.input:block_id'],
            'addBlock' => ['theme_section.input:section_id'],
            'updateBlock' => ['theme_block.input:block_id'],
            'toggleBlock' => ['theme_block.input:block_id'],
            'reorderBlocks' => ['theme_section.input:section_id'],
            'duplicateBlock' => ['theme_block.input:block_id'],
            'deleteBlock' => ['theme_block.input:block_id'],
            'uploadMedia' => ['theme_version.input:version_id'],
            'mediaLibrary' => ['theme_version.input:version_id'],
            'deleteMedia' => ['theme_asset.input:id'],
            'composeLink' => ['link_form'],
            'startPreview' => ['theme_version.input:version_id'],
            'previewLink' => ['theme_version.input:version_id'],
            // Stops previewing whatever this employee's own session was previewing. It names nothing and reads nothing of anybody else's.
            'stopPreview' => ['none'],
        ],
        // The global styles: the colours, the type and the branding of every page of one market's shop front at once. The screen takes a
        // version id from the form, so it is judged by the market of the theme that version belongs to -- the same question the library
        // asks of a publish, and the one write of the theme system that had nobody asking it.
        ThemeSettingsController::class => [
            // No version named is this storefront's own newest draft, which `ThemeManager` resolves; a version NAMED is one the employee
            // asked for by id, and is judged.
            'index' => ['theme_version.input:version?'],
            'update' => ['theme_version.input:version_id'],
        ],
        // Theme Studio: the look of a draft, and its undo and redo. Each names the version it changes.
        ThemeStudioController::class => [
            'saveLook' => ['theme_version.input:version_id'],
            'undo' => ['theme_version.input:version_id'],
            'redo' => ['theme_version.input:version_id'],
            // As `copyToMarket`: the source is the row, and the action itself refuses a destination this employee does not hold.
            'copySections' => ['theme_version.input:version_id'],
            // Kept sections: each request names the version it takes from or puts to, and the action shows no part of a market this employee does not hold.
            'parts' => ['theme_version.input:version_id'],
            'takeParts' => ['theme_version.input:version_id'],
            'keepPart' => ['theme_version.input:version_id'],
            'putPart' => ['theme_version.input:version_id'],
            'forgetPart' => ['theme_version.input:version_id'],
            'guidePictures' => ['theme_version.input:version_id'],
            'describeMedia' => ['theme_asset.input:id'],
            'cropMedia' => ['theme_asset.input:id'],
            'exchangeMedia' => ['theme_version.input:version_id', 'theme_asset.input:id'],
            // The picture itself came with the shop and is no market's; the theme it is copied to is the version's.
            'adoptMedia' => ['theme_version.input:version_id'],
        ],
        // The App Builder: the same engine entered as the app. Its page writes name a page by the id the form posts, so each is judged by
        // the market of the theme the page hangs off.
        AppBuilderController::class => [
            // The front door redirects into the builder, and the five read screens compose the theme the resolver answers for the
            // storefront being composed -- already one of this employee's markets. None of them names a row by id.
            'index' => ['none'],
            'pages' => ['none'],
            'sections' => ['none'],
            'media' => ['none'],
            'templates' => ['none'],
            'health' => ['none'],
            // A page is CREATED in the theme the resolver answers for, which is already one of theirs.
            'storePage' => ['none'],
            'updatePage' => ['experience_page.input:page_id'],
            'deletePage' => ['experience_page.input:page_id'],
        ],
        SeoTranslationController::class => [
            // The screen is polymorphic: `entity_type` says what kind of row `entity_id` is, and only `product` makes it a product id. The
            // list of the twenty most recent translations is narrowed by `StaffCountryProductRowScope` on the model, which leaves the rows
            // of the other kinds alone.
            'index' => ['seo_entity:entity_type,entity_id', 'list'],
            'save' => ['seo_entity:entity_type,entity_id'],
            'delete' => ['seo_entity:entity_type,entity_id'],
        ],
        SeoHealthController::class => [
            'index' => ['list'],
        ],
        SiteMapController::class => [
            // A site map is a platform-wide artefact: the bare file lists the DEFAULT storefront's product addresses and the rest is one
            // file per live market. There is no part of it a restricted employee owns -- generating it rewrites every market's file, and
            // downloading it hands over another market's product addresses -- so the whole screen is unavailable to them. Scoping it by
            // market is the storefront lane's to build (one file per storefront, generated for the markets the employee holds).
            'index' => ['unavailable'],
            'getGenerateAndDownload' => ['unavailable'],
            'getGenerateAndUpload' => ['unavailable'],
            'getDownload' => ['unavailable'],
            'getUpload' => ['unavailable'],
            'getDelete' => ['unavailable'],
        ],
        CollectionController::class => [
            // The scan does not see this one: the preview resolves a collection's products through CollectionResolver, which reads them
            // with the model, so the product scope narrows the preview as soon as the request is bound. A collection itself has no market.
            'index' => ['none'],
            'store' => ['none'],
            'update' => ['none'],
            'delete' => ['none'],
            'preview' => ['list'],
        ],
        InhouseShopController::class => [
            // The page counts the in-house products and the reviews of those products, and it counts ORDERS -- a different subject, which
            // is why the rule names it: a Kuwait employee was shown the number of every market's in-house orders.
            'index' => ['list', 'list:orders'],
            'update' => ['none'],
            'getTemporaryClose' => ['none'],
            'updateVacation' => ['none'],
            'getSetupView' => ['none'],
            'updateSetup' => ['none'],
        ],
    ];

    /** The parts that list rows of a subject other than products, and the subject of `StaffCountryScope` each narrows. */
    private const LISTED_SUBJECTS = [
        'list:orders' => StaffCountryScope::SUBJECT_ORDERS,
        'list:promotions' => StaffCountryScope::SUBJECT_PROMOTIONS,
    ];

    /** The tables a row part may name, and the column of each that points at a product. */
    private const ROW_TABLES = [
        'deal_of_the_day' => ['table' => 'deal_of_the_days', 'column' => 'product_id'],
        'most_demanded' => ['table' => 'most_demandeds', 'column' => 'product_id'],
    ];

    /**
     * The promotions a part may name: the table of each and the column of it the request names the row by, the type its markets are mapped by
     * (`StorefrontVisibility`), and whether the action CHANGES it -- which needs every market it runs in -- or only puts something into it,
     * which needs one of them.
     *
     * @var array<string, array{table: string, column: string, entity: string, is_changed: bool}>
     */
    private const PROMOTIONS = [
        'banner' => ['table' => 'banners', 'column' => 'id', 'entity' => StorefrontVisibility::BANNER, 'is_changed' => true],
        'flash_deal' => ['table' => 'flash_deals', 'column' => 'id', 'entity' => StorefrontVisibility::FLASH_DEAL, 'is_changed' => true],
        'shown_flash_deal' => ['table' => 'flash_deals', 'column' => 'id', 'entity' => StorefrontVisibility::FLASH_DEAL, 'is_changed' => false],
        'clearance_sale' => ['table' => 'stock_clearance_setups', 'column' => 'id', 'entity' => StorefrontVisibility::CLEARANCE_SALE, 'is_changed' => true],
        'clearance_sale_of_shop' => [
            'table' => 'stock_clearance_setups', 'column' => 'shop_id', 'entity' => StorefrontVisibility::CLEARANCE_SALE, 'is_changed' => true,
        ],
    ];

    /**
     * How a theme row reaches its theme. Each step is a table and the column of it that points at the next one, ending at `themes.id`: a
     * block hangs off a section, a section off a version, a version and an asset off the theme itself.
     *
     * @var array<string, list<array{table: string, column: string}>>
     */
    private const THEME_CHAINS = [
        // A theme named directly: no step to walk, the id IS the theme's.
        'theme' => [],
        'theme_version' => [['table' => 'theme_versions', 'column' => 'theme_id']],
        'theme_section' => [['table' => 'theme_sections', 'column' => 'theme_version_id'], ['table' => 'theme_versions', 'column' => 'theme_id']],
        'theme_block' => [['table' => 'theme_blocks', 'column' => 'theme_section_id'], ['table' => 'theme_sections', 'column' => 'theme_version_id'], ['table' => 'theme_versions', 'column' => 'theme_id']],
        'theme_asset' => [['table' => 'theme_assets', 'column' => 'theme_id']],
        // A page of the experience hangs off the theme directly, like an asset: `experience_pages.theme_id` (F-69 made the page rows).
        'experience_page' => [['table' => 'experience_pages', 'column' => 'theme_id']],
    ];

    /** The entity the SEO screens call a product; every other kind of row they handle names no product. */
    private const SEO_PRODUCT_ENTITY = 'product';

    /** @return list<class-string> the controllers whose actions a staff country scope covers in slice 4 */
    public static function controllers(): array
    {
        return array_keys(self::RULES);
    }

    /** @return array<string, list<string>> the rule of every action of a covered controller, by the name of the action */
    public static function rulesOf(string $controller): array
    {
        return self::RULES[ltrim($controller, '\\')] ?? [];
    }

    /** @return list<string>|null */
    public static function ruleOf(string $controller, string $method): ?array
    {
        return self::rulesOf(controller: $controller)[$method] ?? null;
    }

    /**
     * Whether everything the rule says this request names is something the employee may work with. A part that names nothing that can be
     * checked answers false, so a rule nobody understands refuses the request rather than letting it through.
     *
     * @param list<string> $rule
     */
    public static function isCovered(Request $request, array $rule, StaffCountryScope $scope): bool
    {
        if ($rule === []) {
            return false;
        }

        foreach ($rule as $part) {
            $named = self::whatAPartNames(request: $request, part: $part);

            if ($named === null) {
                return false;
            }

            if (!$scope->coversEveryProduct(productIds: $named['products'])
                || !$scope->coversEveryTheme(themeIds: $named['themes'])
                || !self::coversEveryPromotion(promotions: $named['promotions'], scope: $scope)
                || ($named['every_market'] && !$scope->coversWhatEveryMarketShares())) {
                return false;
            }
        }

        return true;
    }

    /**
     * The subjects of `StaffCountryScope` a rule narrows for the rest of the request. Products need none -- they are narrowed as soon as a
     * request is bound -- so only a part that names another subject answers here.
     *
     * @param list<string> $rule
     * @return list<string>
     */
    public static function subjectsOf(array $rule): array
    {
        return array_values(array_intersect_key(self::LISTED_SUBJECTS, array_flip($rule)));
    }

    /**
     * What one part of a rule says this request names, by subject.
     *
     * @return array{products: list<int>, themes: list<int>, promotions: list<array{entity: string, id: int, is_changed: bool}>, every_market: bool}|null
     *                      null when what the part asks for is missing, is not an id at all, names a row that does not exist, is a part nobody
     *                      understands, or is `unavailable` -- each of which is answered like something that does not exist
     */
    public static function whatAPartNames(Request $request, string $part): ?array
    {
        if ($part === 'none' || $part === 'list' || isset(self::LISTED_SUBJECTS[$part])) {
            return self::named();
        }

        if ($part === 'unavailable') {
            return null;
        }

        if ($part === 'every_market') {
            return self::named(everyMarket: true);
        }

        if ($part === 'in_house_clearance_sale') {
            $sale = self::theInHouseClearanceSale();

            return self::named(promotions: $sale, everyMarket: $sale === []);
        }

        if ($part === 'banner_form') {
            return self::named(products: self::productOfAFormThatNamesItsKind(request: $request, kindField: 'resource_type', idField: 'product_id'));
        }

        if ($part === 'link_form') {
            return self::named(products: self::productOfAFormThatNamesItsKind(request: $request, kindField: 'kind', idField: 'reference'));
        }

        if (str_starts_with($part, 'seo_entity:')) {
            [$kindField, $idField] = array_pad(explode(',', substr($part, strlen('seo_entity:')), 2), 2, '');

            return $kindField === '' || $idField === ''
                ? null
                : self::named(products: self::productOfAFormThatNamesItsKind(request: $request, kindField: $kindField, idField: $idField));
        }

        [$subject, $where] = array_pad(explode('.', $part, 2), 2, '');
        [$kind, $name] = array_pad(explode(':', $where, 2), 2, '');
        $optional = str_ends_with($name, '?');
        $name = rtrim($name, '?');

        if ($name === '' || !in_array($kind, ['route', 'input', 'inputs'], true)) {
            return null;
        }

        $value = $kind === 'route' ? $request->route($name) : $request->input($name);

        if ($subject === 'product') {
            return self::named(products: match (true) {
                $kind === 'inputs' => StaffRouteIds::many(value: $value),
                $optional && StaffRouteIds::blank(value: $value) => [],
                default => StaffRouteIds::one(value: $value),
            });
        }

        if ($kind === 'inputs') {
            return null;
        }

        if (isset(self::ROW_TABLES[$subject])) {
            return self::named(products: self::productOfARow(subject: $subject, rowId: $value));
        }

        if (isset(self::PROMOTIONS[$subject])) {
            return self::named(promotions: self::promotionOfARow(subject: $subject, rowId: $value));
        }

        if (isset(self::THEME_CHAINS[$subject])) {
            if ($optional && StaffRouteIds::blank(value: $value)) {
                return self::named();
            }

            return self::named(themes: self::themeOfARow(subject: $subject, rowId: $value));
        }

        return null;
    }

    /**
     * What a part names, by subject; a part that names nothing leaves them all empty, and one whose row is not there names null.
     *
     * @param list<int>|null $products
     * @param list<int>|null $themes
     * @param list<array{entity: string, id: int, is_changed: bool}>|null $promotions
     * @return array{products: list<int>, themes: list<int>, promotions: list<array{entity: string, id: int, is_changed: bool}>, every_market: bool}|null
     */
    private static function named(?array $products = [], ?array $themes = [], ?array $promotions = [], bool $everyMarket = false): ?array
    {
        return $products === null || $themes === null || $promotions === null
            ? null
            : ['products' => $products, 'themes' => $themes, 'promotions' => $promotions, 'every_market' => $everyMarket];
    }

    /** @param list<array{entity: string, id: int, is_changed: bool}> $promotions */
    private static function coversEveryPromotion(array $promotions, StaffCountryScope $scope): bool
    {
        foreach ($promotions as ['entity' => $entity, 'id' => $id, 'is_changed' => $isChanged]) {
            $isCovered = $isChanged
                ? $scope->coversEveryPromotion(entityType: $entity, promotionIds: [$id])
                : $scope->isShownEveryPromotion(entityType: $entity, promotionIds: [$id]);

            if (!$isCovered) {
                return false;
            }
        }

        return true;
    }

    /**
     * The product a form points at when the form says what KIND of thing it points at. A banner posts `resource_type` and one id per kind of
     * resource, a composed link posts `kind` and a `reference`, and the SEO screens post `entity_type` and an `entity_id`: in all three the
     * id is a PRODUCT id only when the kind says so, and a form that heads a category page names a category there and no product at all.
     *
     * @return list<int>|null
     */
    private static function productOfAFormThatNamesItsKind(Request $request, string $kindField, string $idField): ?array
    {
        if ((string) $request->input($kindField) !== self::SEO_PRODUCT_ENTITY) {
            return [];
        }

        return StaffRouteIds::one(value: $request->input($idField));
    }

    /** @return list<int>|null */
    private static function productOfARow(string $subject, mixed $rowId): ?array
    {
        $row = StaffRouteIds::one(value: $rowId);
        if ($row === null) {
            return null;
        }

        $productId = DB::table(self::ROW_TABLES[$subject]['table'])->where('id', $row[0])->value(self::ROW_TABLES[$subject]['column']);

        return $productId === null ? null : [(int) $productId];
    }

    /** @return list<array{entity: string, id: int, is_changed: bool}>|null */
    private static function promotionOfARow(string $subject, mixed $rowId): ?array
    {
        ['table' => $table, 'column' => $column, 'entity' => $entity, 'is_changed' => $isChanged] = self::PROMOTIONS[$subject];
        $row = StaffRouteIds::one(value: $rowId);
        $id = $row === null ? null : DB::table($table)->where($column, $row[0])->value('id');

        return $id === null ? null : [['entity' => $entity, 'id' => (int) $id, 'is_changed' => $isChanged]];
    }

    /** @return list<array{entity: string, id: int, is_changed: bool}> nothing while the in-house shop has no clearance sale yet */
    private static function theInHouseClearanceSale(): array
    {
        ['table' => $table, 'entity' => $entity, 'is_changed' => $isChanged] = self::PROMOTIONS['clearance_sale'];

        return DB::table($table)->where('setup_by', 'admin')->pluck('id')
            ->map(static fn (mixed $id): array => ['entity' => $entity, 'id' => (int) $id, 'is_changed' => $isChanged])
            ->all();
    }

    /**
     * The theme a theme row belongs to, followed one table at a time. A step that finds nothing ends the walk: a row that is gone, or hangs
     * off one that is, belongs to no theme and so to no market, and is answered like something that does not exist.
     *
     * @return list<int>|null
     */
    private static function themeOfARow(string $subject, mixed $rowId): ?array
    {
        $row = StaffRouteIds::one(value: $rowId);
        if ($row === null) {
            return null;
        }

        $id = $row[0];
        foreach (self::THEME_CHAINS[$subject] as $step) {
            $id = DB::table($step['table'])->where('id', $id)->value($step['column']);

            if ($id === null) {
                return null;
            }
        }

        return [(int) $id];
    }
}
