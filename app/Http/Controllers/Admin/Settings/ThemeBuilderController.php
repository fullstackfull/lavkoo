<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\BaseController;
use App\Http\Middleware\MeetOtherEditorsOfAThemeDraft;
use App\Http\Middleware\RememberThemeDraft;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\Shop;
use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use App\Services\Theme\Studio\ThemeDraftHistory;
use App\Services\Theme\Studio\ThemeLookEditor;
use App\Services\Theme\Studio\ThemeParts;
use App\Services\Theme\Studio\ThemeStudioWords;
use App\Services\Theme\ThemeCopyToMarket;
use App\Services\Theme\Channel;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\Components\MarketsAsked;
use App\Services\Theme\Components\SettingVersions;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Theme\ContentSource;
use App\Services\Theme\ExperiencePageService;
use App\Services\Theme\LinkComposer;
use App\Services\Theme\PageSubject;
use App\Services\Theme\SectionReadiness;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Starters\StarterContent;
use App\Services\Theme\Studio\ReadyPictures;
use App\Services\Theme\Studio\ThemeMedia;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemeStorefrontSelection;
use App\Services\Theme\ThemeAssetService;
use App\Services\Theme\ThemePermissionService;
use App\Services\Theme\ThemePreviewToken;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemeManager;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Uri;

/**
 * Visual Theme Builder (Phase 1.2).
 *
 * The editor UI is a thin client over ThemeBuilderService: it renders the structure panel from
 * getPageStructure(), the settings panel from the SectionRegistry schema, and posts mutations back
 * as JSON. Everything is scoped to a DRAFT version — the service refuses published ones, so the
 * live storefront cannot be edited by accident.
 */
class ThemeBuilderController extends BaseController
{
    public function __construct(
        private readonly ThemeBuilderService $builder,
        private readonly SectionRegistry     $registry,
        private readonly ThemeManager        $themeManager,
        private readonly ThemeAssetService   $assets,
        private readonly ExperiencePageService $pages,
        private readonly StorefrontThemeResolver $themes,
        private readonly ThemeStorefrontSelection $selection,
        private readonly ThemeMedia $media,
        private readonly ThemeLookEditor $look,
        private readonly ThemeDraftHistory $history,
        private readonly ThemeCopyToMarket $copies,
        private readonly ThemeParts $parts,
    )
    {
            // Slice 4 of the staff country scopes (GCC-14c): a restricted employee reaches only the products of their own countries on
        // these screens, and only the themes of their own markets. Inert while the switch is off.
        $this->middleware(ScopePromotionsToStaffCountries::class);
        $this->middleware([MeetOtherEditorsOfAThemeDraft::class, RememberThemeDraft::class])->only([
            'addSection', 'updateSection', 'reorderSections', 'toggleSection', 'duplicateSection', 'deleteSection', 'updateDeliveryRules',
            'addBlock', 'updateBlock', 'toggleBlock', 'reorderBlocks', 'duplicateBlock', 'deleteBlock',
        ]);
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        // Before anything is resolved: an explicit `storefront` parameter is honoured and remembered, so the draft, the pages and the
        // pickers below are all about one market rather than about whichever row the database answered first (F-15).
        if ($request !== null) {
            $this->selection->current(request: $request);
        }

        $versionId = $request?->get('version');
        $version = $versionId
            ? ThemeVersion::find($versionId)
            : $this->resolveEditableDraft($request);

        // Opening a named version IS choosing its storefront (F-15): the selector follows, so the page the admin asked for is the page
        // they get and the mutations of that page are not refused for working on a market the session still remembered. A version of a
        // market this employee may not reach never arrives here -- the staff scope answers 404 before the controller runs.
        if ($version?->theme && $request !== null) {
            $opened = $this->themes->storefrontOf(theme: $version->theme);
            if ($this->selection->mayReach($opened)) {
                $request->merge([ThemeStorefrontSelection::REQUEST_KEY => $opened]);
                $this->selection->current(request: $request);
            }
        }

        // Which channel this builder session is composing for. The App Builder opens on the
        // customer app; the theme editor keeps opening on the web, and both drive the same engine.
        $channel = Channel::normalize($request?->get('channel')) ?? Channel::WEB;

        // A theme that predates the page table — or arrived through an import — gains its pages the first time somebody opens the builder,
        // rather than needing a command. Before the pages are listed, or that first opening shows the home whatever page was asked for.
        if ($version?->theme && $this->builder->isEditable($version)) {
            $this->pages->ensureSystemPages($version->theme);
        }

        // The pages this theme actually has, rather than a list written into three files. Falls
        // back to the guaranteed system pages while the pages table is still being migrated.
        $pages = $version?->theme
            ? $this->pages->forChannel($version->theme->id, $channel)
            : $this->pages->forChannel(0, $channel);
        $pages = $channel === Channel::VENDOR_APP ? $pages : [...$pages, ...ShopScreens::pages()];

        $slugs = array_column($pages, 'slug');
        $page = $request?->get('page', 'home') ?: 'home';
        $page = in_array($page, $slugs, true) ? $page : ($slugs[0] ?? 'home');

        // Activate live preview for the version being edited so the builder's storefront iframe renders
        // this exact draft (its sections + global settings). Session-scoped and admin-only, exactly like
        // the explicit Preview button — nothing leaks to customers.
        if ($version) {
            app(StorefrontThemeRenderer::class)->startPreviewing(version: $version);
        }

        if ($version && $this->builder->isEditable($version)) {
            // Register any banner-backed blocks composed before the smart link existed, so Banner
            // Setup catches up the moment the builder opens.
            app(\App\Services\Theme\ThemeBannerLink::class)->syncVersion($version);
        }

        return view('admin-views.theme.builder', [
            'bannerGaps'    => $version ? $this->bannerGaps($version, $page) : [],
            'version'       => $version,
            'theme'         => $version?->theme,
            'page'          => $page,
            'previewUrl'    => $version ? $this->previewAddress(version: $version, page: $page, channel: $channel) : route('home'),
            'look'          => $version ? $this->look->read($version) : null,
            'lookSchema'    => $version ? $this->look->schema() : null,
            'history'       => $version ? $this->history->depth($version) : null,
            'stamp'         => $version ? $this->history->stampOf($version) : null,
            'keepsParts'    => $this->parts->canKeep(),
            'marketNames'   => $this->namesOf(markets: SettingVersions::markets()),
            'marketName'    => $this->marketToldOf(version: $version),
            'copyMarkets'   => $version ? $this->marketsToCopyTo($version) : [],
            'structure'     => $version ? $this->builder->getPageStructure($version, $page) : [],
            'sectionTypes'  => $version ? $this->registry->forPage($page) : [],
            // The same types, grouped into the families the picker browses by.
            'sectionCatalogue' => $version ? $this->registry->catalogue($page) : [],
            'described'     => $version ? ThemeStudioWords::describing($this->registry->forPage($page) + array_intersect_key($this->registry->types(), [ShopScreens::THE_PAGE => true])) : [],
            'blockLabels'   => array_map(fn ($block) => $block['label'], $this->registry->blockTypes()),
            'goLive'        => $version ? $this->goLiveState($version) : null,
            // What the customer app will and will not show of this version — surfaced while the
            // merchant can still act on it, not discovered on a shopper's phone (spec §54–55).
            'compatibility' => $version ? app(\App\Services\Theme\ThemeCompatibilityReport::class)->for($version) : null,
            // And what would stop it going live at all: a section added and never finished shows
            // here, beside the panel that fixes it, instead of on the storefront.
            'publishCheck'  => $version ? app(\App\Services\Theme\PublishValidator::class)->inspect($version) : null,
            // How many shoppers actually reached each section over the last month. The builder
            // answers what was arranged; this is the only thing that answers whether it worked.
            'reach'         => $version ? app(\App\Services\Theme\SectionReach::class)->visitors() : [],
            'themeSettings' => $this->themeManager->resolveSettings($version),
            'pages'         => $pages,
            'channel'       => $channel,
            // The languages a text field can carry an override for — every live language except
            // the default, whose text is the base value itself.
            'localeOverrides' => \App\Services\Theme\LocalisedSettings::overridable(),
            // Live customer segments, offered beside guest/customer in the Visibility tab.
            'segmentAudiences' => \Illuminate\Support\Facades\Schema::hasTable('customer_segments')
                ? \App\Models\CustomerSegment::query()->where('status', true)->orderBy('name')
                    ->pluck('name', 'key')->all()
                : [],
            'editable'      => $version ? $this->builder->isEditable($version) : false,
            'uploadAccept'  => '.' . implode(',.', ThemeAssetService::acceptedExtensions()),
            // Which storefront this builder session is composing for, and the other ones the admin may switch to. Empty while themes do
            // not belong to storefronts, which is what the view renders no selector for.
            'storefrontChoices' => $this->selection->isOffered() ? $this->selection->options() : [],
            'selectedStorefront' => $this->selection->current(request: $request),
        ]);
    }

    /** Whose shop window is being arranged, by market and currency; nothing where the shop has one alone. */
    private function marketToldOf(?ThemeVersion $version): string
    {
        $market = $version?->theme ? $this->themes->storefrontOf(theme: $version->theme) : null;

        return StorefrontChoice::isTold(country: $market) ? ProductCountry::label(country: $market) : '';
    }

    /**
     * @param  array<int, string>  $markets
     * @return array<string, string>
     */
    private function namesOf(array $markets): array
    {
        return array_combine($markets, array_map(static fn (string $market): string => ProductCountry::label(country: $market), $markets));
    }

    /** The page being arranged, as the website draws it; composing for the app, with the sections and the values the app is sent. */
    private function previewAddress(ThemeVersion $version, string $page, string $channel): string
    {
        $surface = $channel === Channel::CUSTOMER_APP ? [StorefrontThemeRenderer::PREVIEW_SURFACE_KEY => $channel] : [];

        return Uri::of($this->themes->previewAddressOf(version: $version, page: $page))
            ->withQuery([StorefrontThemeRenderer::PREVIEW_VERSION_KEY => $version->id] + $surface)
            ->value();
    }

    /** @return array<string, string> the markets a section of this version can be sent to, as this employee may name them */
    private function marketsToCopyTo(ThemeVersion $version): array
    {
        return array_intersect_key($this->selection->options(), array_flip($this->copies->marketsFor($version)));
    }

    /** Each component by itself, in every arrangement, worn in the look of one version. It only reads. */
    public function components(Request $request): View
    {
        $version = ThemeVersion::query()->with('theme')->findOrFail($request->integer('version'));
        $request->merge([ThemeStorefrontSelection::REQUEST_KEY => $this->themes->storefrontOf(theme: $version->theme)]);
        $this->selection->current(request: $request);
        app(StorefrontThemeRenderer::class)->startPreviewing(version: $version);
        $hasLook = isset($this->themeManager->resolveSettings($version)['experience']);
        $types = $this->registry->types();
        $words = ThemeStudioWords::describing($types);

        return view('admin-views.theme.components', [
            'version' => $version,
            'address' => $this->previewAddress(version: $version, page: 'home', channel: Channel::WEB),
            'surfaceKey' => StorefrontThemeRenderer::PREVIEW_SURFACE_KEY,
            'appSurface' => Channel::CUSTOMER_APP,
            'categories' => ThemeStudioWords::categories(),
            'components' => array_map(fn (string $type): array => $this->componentCard($type) + [
                'label' => $words[$types[$type]['label']],
                'hint' => $words[$types[$type]['hint'] ?? $types[$type]['label']],
                'category' => $types[$type]['category'],
                'schema' => array_filter(
                    $this->localizeSchema($this->registry->editableSchemaFor(type: $type, page: $types[$type]['pages'][0], hasLook: $hasLook)),
                    static fn (array $field): bool => in_array($field['type'], ['select', 'boolean', 'number', 'color'], true),
                ),
            ], array_combine(array_keys($types), array_keys($types))),
            'options' => ThemeStudioWords::options(),
        ]);
    }

    public function addSection(Request $request): JsonResponse
    {
        $version = ThemeVersion::find($request['version_id']);
        if (!$version) {
            return $this->fail(translate('theme_version_not_found'));
        }

        $section = $this->builder->addSection($version, (string) $request['page'], (string) $request['type']);
        foreach ($section === null ? [] : ComponentLibrary::sections()[$section->type]['starts_with'] ?? [] as $card) {
            $this->builder->addBlock(section: $section, type: $card);
        }

        return $section
            ? $this->ok(['section' => $this->builder->getPageStructure($version, (string) $request['page'])])
            : $this->fail(translate('this_section_could_not_be_added_the_version_may_be_published'));
    }

    public function updateSection(Request $request): JsonResponse
    {
        $section = ThemeSection::find($request['section_id']);
        if (!$section) {
            return $this->fail(translate('section_not_found'));
        }

        $settings = $request->get('settings', []);
        $saved = $this->builder->updateSection($section, is_array($settings) ? $settings : []);

        return $saved
            ? $this->ok(['settings' => $section->fresh()->settings])
            : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    public function reorderSections(Request $request): JsonResponse
    {
        $version = ThemeVersion::find($request['version_id']);
        if (!$version) {
            return $this->fail(translate('theme_version_not_found'));
        }

        $ids = $request->get('order', []);
        $done = $this->builder->reorderSections($version, (string) $request['page'], is_array($ids) ? $ids : []);

        return $done ? $this->ok() : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    public function toggleSection(Request $request): JsonResponse
    {
        $section = ThemeSection::find($request['section_id']);
        if (!$section) {
            return $this->fail(translate('section_not_found'));
        }

        $done = $this->builder->setSectionVisibility($section, $request->boolean('visible'));

        return $done ? $this->ok(['is_visible' => $section->fresh()->is_visible]) : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    public function duplicateSection(Request $request): JsonResponse
    {
        $section = ThemeSection::find($request['section_id']);
        if (!$section) {
            return $this->fail(translate('section_not_found'));
        }

        $copy = $this->builder->duplicateSection($section);

        return $copy ? $this->ok(['id' => $copy->id]) : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    public function deleteSection(Request $request): JsonResponse
    {
        $section = ThemeSection::find($request['section_id']);
        if (!$section) {
            return $this->fail(translate('section_not_found'));
        }

        $done = $this->builder->deleteSection($section);

        return $done ? $this->ok() : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    /**
     * Settings schema for a section type, together with the SAVED settings of the section being
     * edited — the right-hand panel renders its form from both.
     *
     * The saved settings are not optional extra data. Without them the form fell back to schema
     * defaults for every field, so opening a configured section showed defaults, and because the
     * autosave posts the whole form, editing one field overwrote every other setting on that
     * section with its default. That is silent data loss on a merchant's theme.
     */
    public function sectionSchema(Request $request): JsonResponse
    {
        $type = (string) $request['type'];

        if (!$this->registry->has($type)) {
            return $this->fail(translate('unknown_section_type'));
        }

        $settings = [];
        $blocks = [];
        $page = 'home';
        $hasLook = true;
        if ($request->filled('section_id')) {
            $section = ThemeSection::find($request['section_id']);
            // Normalising here means the form receives coerced values and drops stale keys, exactly
            // as the storefront sees them — so what is edited is what renders.
            if ($section && $section->type === $type) {
                $settings = $this->registry->normalizeSettings($type, $section->settings ?? []);
                $blocks = $this->builder->getBlocks($section);
                $page = $section->page;
                $hasLook = isset($this->themeManager->resolveSettings($section->version)['experience']);
            }
        }
        $schema = $this->registry->editableSchemaFor(type: $type, page: $page, hasLook: $hasLook, settings: $settings);

        return $this->ok([
            'schema'       => $this->localizeSchema(
                app(\App\Services\Theme\ThemeBannerLink::class)->hydrateSchema($schema),
                $settings,
            ),
            'settings'     => $settings,
            // The builder splits the form into Content / Design tabs; the registry decides which
            // fields belong where, so a new section type needs no UI change.
            'contentKeys'  => array_keys($this->registry->ownSchemaFor($type)),
            // The same keys, split into the drawers the inspector opens: what it shows, how it is
            // arranged, where it leads, and what the merchant types.
            'fieldGroups'  => $this->registry->fieldGroupsFor($type),
            'styleKeys'    => array_values(array_intersect(array_keys($schema), array_keys($this->registry->commonSchema()))),
            'component'    => $this->componentCard($type),
            'accepts'      => $this->registry->blockTypesFor($type),
            'blockLabels'  => $this->blockLabelMap($type),
            'blocks'       => $blocks,
            'dataNote'     => $this->dataNote($type, $settings, $blocks),
            'delivery'     => isset($section) && $section
                ? $this->builder->deliverySummary($section)
                : null,
            'links'        => $this->linkContext($this->registry->schemaFor($type), $settings),
        ]);
    }

    /**
     * Save a section's delivery rules — schedule window, platforms, audience.
     *
     * Separate from updateSection on purpose: settings live in the normalized JSON blob the
     * storefront renders from, while these are indexed columns the delivery pipeline filters on.
     * One endpoint per storage shape keeps each side's validation honest.
     */
    public function updateDeliveryRules(Request $request): JsonResponse
    {
        $section = ThemeSection::find($request['section_id']);
        if (!$section) {
            return $this->fail(translate('section_not_found'));
        }

        $saved = $this->builder->setDeliveryRules($section, [
            'starts_at' => $request->input('starts_at'),
            'ends_at'   => $request->input('ends_at'),
            'platforms' => $request->input('platforms'),
            'audience'  => $request->input('audience'),
            'channels'  => $request->input('channels'),
        ]);

        return $saved
            ? $this->ok(['delivery' => $this->builder->deliverySummary($section->fresh())])
            : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    /**
     * Warning for a section that draws its content from the catalogue and would currently render
     * nothing — a flash-deal countdown with no running deal, a review wall with no reviews.
     *
     * These sections deliberately output nothing rather than an empty frame, which looks to a
     * merchant like a broken option ("the timer is not working"). Naming the missing data, and
     * where to create it, is the difference between a bug report and a two-minute fix.
     */
    private function dataNote(string $type, array $settings, array $blocks = []): ?string
    {
        if (($settings[PageSubject::FROM] ?? null) === PageSubject::THE_PAGE) {
            return null;
        }
        $resolver = app(\App\Services\Theme\SectionDataResolver::class);

        return match ($type) {
            'vendor_showcase' => (int) ($settings['shop_id'] ?? 0) > 0
                ? $this->noteOnShopsThatSellElsewhere($settings['shop_id'])
                : translate('no_vendor_chosen_yet_pick_one_so_this_section_can_render'),
            'vendor_slider' => $this->noteOnShopsThatSellElsewhere($settings['shop_ids'] ?? null) ?? ($resolver->vendors(1)->isNotEmpty()
                ? null
                : translate('no_active_shops_yet_so_this_section_stays_hidden')),
            'category_showcase' => (int) ($settings['category_id'] ?? 0) > 0
                ? null
                : translate('no_category_chosen_yet_pick_one_so_this_section_can_render'),
            'product_slider' => match (true) {
                ($settings['source'] ?? '') === 'manual' && empty($settings['product_ids'])
                    => translate('pick_the_products_this_section_should_show'),
                in_array($settings['source'] ?? '', ['category', 'brand'], true) && empty($settings['source_id'])
                    => translate('pick_the_category_or_brand_this_section_should_show'),
                default => null,
            },
            'flash_deal' => $resolver->flashDeal((int) ($settings['deal_id'] ?? 0) ?: null)
                ? null
                : ((int) ($settings['deal_id'] ?? 0) > 0
                    ? translate('the_deal_you_picked_has_ended_so_this_section_stays_hidden_pick_another_one')
                    : translate('no_flash_deal_is_running_right_now_so_this_section_stays_hidden_create_one_under_promotion_flash_deals')),
            'testimonials' => $resolver->testimonials((int) ($settings['limit'] ?? 3), (int) ($settings['min_rating'] ?? 4))->isNotEmpty()
                ? null
                : translate('no_approved_reviews_match_this_rating_yet_so_this_section_stays_hidden'),
            'store_banner' => count($resolver->dashboardBanners((string) ($settings['banner_type'] ?? 'Main Banner'), (int) ($settings['limit'] ?? 6)))
                ? null
                : translate('no_published_banners_of_this_type_yet_add_one_under_promotion_banners'),
            default => $this->whatItWaitsFor($type, $settings, $blocks),
        };
    }

    /** Every shop is offered to every market, so a section can be given shops that sell nothing in the one it is composed for. */
    private function noteOnShopsThatSellElsewhere(string|array|int|null $picked): ?string
    {
        $shopIds = ContentSource::pickedIds(is_int($picked) ? (string) $picked : $picked);
        $isSomethingSoldHere = $shopIds === [] || Shop::query()->whereIn('id', $shopIds)
            ->where(fn (Builder $shop) => $shop
                ->where('author_type', 'admin')
                ->orWhereHas('products', fn (Builder $product) => $this->selection->narrowProducts($product->active())))
            ->exists();

        return $isSomethingSoldHere ? null : translate('the_shops_you_picked_sell_nothing_in_this_market_so_this_section_stays_hidden_here');
    }

    /** Why a component whose definition says what it needs would draw nothing yet. */
    private function whatItWaitsFor(string $type, array $settings, array $blocks): ?string
    {
        if (!isset(ComponentLibrary::sections()[$type]['needs']) && $type !== 'social_links') {
            return null;
        }
        $reason = app(SectionReadiness::class)->verdict(type: $type, settings: $settings, blocks: $blocks)['reason_key'];

        return $reason === null ? null : translate($reason);
    }

    /** What the library says about one component, beside its settings. */
    private function componentCard(string $type): array
    {
        $definition = ComponentLibrary::sections()[$type];

        return [
            'accessibility' => array_map(static fn (string $note): string => translate("component_{$note}"), $definition['accessibility']),
            'performance' => translate('how_heavy_it_makes_the_page') . ': ' . translate("component_{$definition['performance']}"),
            'app' => is_array($definition['app']) ? $definition['app']['engine'] : 0,
            'app_reason' => is_array($definition['app']) ? null : translate($definition['app']),
        ];
    }

    /**
     * One picker parameter as a single string, or empty when it is not one.
     *
     * Every value here comes off a URL the inspector builds and anybody can hand-edit, so any of
     * them can arrive as an array — `?resource[]=x`. Casting one to a string is a PHP warning this
     * application's handler turns into a throw, which 500s the picker instead of simply answering
     * with no options. A term nobody can spell is not searched, and an unreadable resource name
     * falls through to the match's default arm.
     */
    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key, '');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Catalogue records a `resource` field can pick from — categories, brands, products, flash
     * deals — as {value,label} pairs.
     *
     * Read-only and admin-scoped like the rest of the builder. The list is capped and filtered by
     * an optional search term so a store with fifty thousand products still answers instantly.
     *
     * Narrowed to the storefront being composed for (F-15, criterion 2). It offered every country's
     * rows, so a section composed in the Emirati builder could be pointed at a Saudi product that
     * the Emirati storefront does not sell and would render nothing there. Products are narrowed by
     * the country that OWNS them (B-01); categories, brands and flash deals are central rows whose
     * visibility differs per market (GCC-08, GCC-18), so they are narrowed by the visibility mapping
     * that already answers for a named country.
     */
    public function resources(Request $request): JsonResponse
    {
        // The pickers are asked for by the builder's own script, which carries the storefront it is composing for; an older page that
        // carries none falls back to the one remembered in the session, which is what the screen it was opened from chose.
        $this->selection->current(request: $request);

        $term = $this->queryString($request, 'q');
        $like = '%' . $term . '%';
        $limit = 40;

        $rows = match ($this->queryString($request, 'resource')) {
            'category' => $this->selection->narrowOffered(\App\Models\Category::query(), \App\Services\Storefront\StorefrontVisibility::CATEGORY)
                ->when($term !== '', fn ($query) => $query->where('name', 'like', $like))
                ->orderBy('position')->orderBy('priority')
                ->take($limit)->get(['id', 'name', 'position'])
                ->map(fn ($category) => [
                    'value' => $category->id,
                    // The level tells a merchant why two categories share a name.
                    'label' => $category->name . ($category->position ? ' (' . translate('Sub_category') . ')' : ''),
                ]),
            'brand' => $this->selection->narrowOffered(\App\Models\Brand::query(), \App\Services\Storefront\StorefrontVisibility::BRAND)
                ->when($term !== '', fn ($query) => $query->where('name', 'like', $like))
                ->where('status', 1)->orderBy('name')
                ->take($limit)->get(['id', 'name'])
                ->map(fn ($brand) => ['value' => $brand->id, 'label' => $brand->name]),
            'product' => $this->selection->narrowProducts(\App\Models\Product::active())
                ->when($term !== '', fn ($query) => $query->where('name', 'like', $like))
                ->latest('id')
                ->take($limit)->get(['id', 'name'])
                ->map(fn ($product) => ['value' => $product->id, 'label' => $product->name]),
            // A shop belongs to no market yet (B-09), so every shop is still offered; what is narrowed is the figure beside it, which an
            // operator reads as "how much of this storefront's catalogue this shop fills" and which used to be the platform's total.
            // Those that sell here stand first, for a shop that does not sell here shows nothing on this storefront.
            'shop' => \App\Models\Shop::active()
                ->when($term !== '', fn ($query) => $query->where('name', 'like', $like))
                ->withCount(['products' => fn ($query) => $this->selection->narrowProducts($query->active())])
                ->orderByRaw('(products_count > 0) desc')->orderBy('name')
                ->take($limit)->get()
                ->map(fn ($shop) => [
                    'value' => $shop->id,
                    'label' => $shop->name . ' (' . countOf(of: 'product', count: $shop->products_count) . ')',
                ]),
            'profile' => app(\App\Services\Profiles\ProfileDirectory::class)->toChooseFrom(words: $term, most: $limit),
            'flash_deal' => $this->selection->narrowOffered(\App\Models\FlashDeal::where('deal_type', 'flash_deal'), \App\Services\Storefront\StorefrontVisibility::FLASH_DEAL)
                ->when($term !== '', fn ($query) => $query->where('title', 'like', $like))
                ->orderByDesc('id')
                ->take($limit)->get(['id', 'title', 'status', 'end_date'])
                ->map(fn ($deal) => [
                    'value' => $deal->id,
                    'label' => $deal->title . ' (' . ($deal->status ? translate('active') : translate('inactive')) . ')',
                ]),
            // Dynamic collections a section can be sourced from (Phase 3.1). Live ones only:
            // offering a disabled collection would compose a section that renders nothing.
            'product_collection' => !app(\App\Services\Commerce\CollectionResolver::class)->ready()
                ? collect()
                : \App\Models\ProductCollection::query()->live()
                    ->when($term !== '', fn ($query) => $query->where('name', 'like', $like))
                    ->orderBy('name')
                    ->take($limit)->get(['id', 'name', 'sort_by'])
                    ->map(fn ($row) => [
                        'value' => $row->id,
                        'label' => $row->name . ' (' . translate($row->sort_by) . ')',
                    ]),

            // Pages the merchant composed. Valued by slug rather than id: the slug is what both
            // clients ask for, and what survives an export and an import. Scoped to the channel
            // being composed, so an app-only page — the kind the App Builder creates — is offered
            // where the app will read it and hidden where the web would 404 on it.
            'experience_page' => collect($this->pages->forChannel(
                (int) ($this->themes->activeTheme()?->id ?? 0),
                Channel::normalize($request->get('channel')) ?? Channel::WEB,
            ))
                ->filter(fn (array $page) => $page['enabled']
                    // Only pages a shopper can be sent to. Home has its own address, and the
                    // header and footer are fragments of other pages, not destinations.
                    && $page['kind'] === \App\Models\ExperiencePage::KIND_CUSTOM
                    && ($term === '' || str_contains(strtolower($page['title'] . ' ' . $page['slug']), strtolower($term))))
                ->map(fn (array $page) => ['value' => $page['slug'], 'label' => $page['title'] . ' (/p/' . $page['slug'] . ')'])
                ->values(),

            default => collect(),
        };

        return $this->ok(['options' => $rows->values()->all()]);
    }

    /**
     * Translate the human-facing parts of a schema before it reaches the inspector.
     *
     * The registry stores translation KEYS so it stays a pure catalogue; the form is what a
     * merchant reads, and an Arabic dashboard should not show English field names.
     *
     * @param  array<string, mixed>  $settings  what the section or the card holds, which decides the markets a picture is asked for
     */
    private function localizeSchema(array $schema, array $settings = []): array
    {
        foreach ($schema as $key => $field) {
            $schema[$key]['label'] = translate($field['label'] ?? $key);
            if (!empty($field['versions'])) {
                $schema[$key]['markets'] = $this->namesOf(markets: MarketsAsked::toGiveAValueOfTheirOwn(key: $key, settings: $settings));
            }
            foreach (['hint', 'website_only'] as $note) {
                if (!empty($field[$note])) {
                    $schema[$key][$note] = translate($field[$note]);
                }
            }
        }

        return $schema;
    }

    /** Labels for already-picked ids, so the inspector can show names instead of numbers. */
    public function resourceLabels(Request $request): JsonResponse
    {
        $this->selection->current(request: $request);

        $ids = array_values(array_filter(array_map('intval', explode(',', $this->queryString($request, 'ids'))), fn ($id) => $id > 0));
        if ($ids === []) {
            return $this->ok(['options' => []]);
        }

        $rows = match ($this->queryString($request, 'resource')) {
            'category'   => \App\Models\Category::whereIn('id', $ids)->get(['id', 'name'])
                ->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'brand'      => \App\Models\Brand::whereIn('id', $ids)->get(['id', 'name'])
                ->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'product'    => \App\Models\Product::whereIn('id', $ids)->get(['id', 'name'])
                ->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'shop'       => \App\Models\Shop::whereIn('id', $ids)->get(['id', 'name'])
                ->map(fn ($row) => ['value' => $row->id, 'label' => $row->name]),
            'profile'    => app(\App\Services\Profiles\ProfileDirectory::class)->toChooseFrom(ids: $ids),
            'flash_deal' => \App\Models\FlashDeal::whereIn('id', $ids)->get(['id', 'title'])
                ->map(fn ($row) => ['value' => $row->id, 'label' => $row->title]),
            default      => collect(),
        };

        // Keep the merchant's own order, which is what a hand-picked list means.
        $ordered = $rows->sortBy(fn ($row) => array_search((int) $row['value'], $ids, true))->values();

        return $this->ok(['options' => $ordered->all()]);
    }

    /** Schema + saved settings for one block, so the inspector can render its form. */
    public function blockSchema(Request $request): JsonResponse
    {
        $block = ThemeBlock::find($request['block_id']);
        if (!$block) {
            return $this->fail(translate('block_not_found'));
        }

        $settings = $this->registry->normalizeBlockSettings($block->type, $block->settings ?? []);

        return $this->ok([
            'schema'   => $this->localizeSchema(
                app(\App\Services\Theme\ThemeBannerLink::class)->hydrateSchema($this->registry->blockSchemaFor($block->type)),
                $settings,
            ),
            'settings' => $settings,
            'type'     => $block->type,
            'label'    => $this->registry->blockLabel($block->type, $block->settings ?? []),
            'links'    => $this->linkContext($this->registry->blockSchemaFor($block->type), $settings),
        ]);
    }

    public function addBlock(Request $request): JsonResponse
    {
        $section = ThemeSection::find($request['section_id']);
        if (!$section) {
            return $this->fail(translate('section_not_found'));
        }

        $type = (string) ($request['type'] ?: $this->registry->defaultBlockType($section->type));
        $block = $this->builder->addBlock(section: $section, type: $type, after: ThemeBlock::find($request->integer('after')));

        return $block
            ? $this->ok(['id' => $block->id, 'blocks' => $this->builder->getBlocks($section->fresh())])
            : $this->fail(translate('this_block_could_not_be_added_check_the_type_and_that_the_version_is_a_draft'));
    }

    public function updateBlock(Request $request): JsonResponse
    {
        $block = ThemeBlock::find($request['block_id']);
        if (!$block) {
            return $this->fail(translate('block_not_found'));
        }

        $settings = $request->get('settings', []);
        $settings = is_array($settings) ? $settings : [];
        // Saving may give the block a banner row the open form has not heard of. A picker nobody touched keeps the stored link.
        if ($request->has('banner_was') && (string) $request['banner_was'] === (string) ($settings['banner_id'] ?? '')) {
            $settings['banner_id'] = $block->settings['banner_id'] ?? null;
        }
        $saved = $this->builder->updateBlock($block, $settings);

        return $saved
            ? $this->ok([
                'settings' => $block->fresh()->settings,
                'blocks'   => $this->builder->getBlocks($block->section),
            ])
            : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    public function toggleBlock(Request $request): JsonResponse
    {
        $block = ThemeBlock::find($request['block_id']);
        if (!$block) {
            return $this->fail(translate('block_not_found'));
        }

        $done = $this->builder->setBlockVisibility($block, $request->boolean('visible'));

        return $done
            ? $this->ok(['blocks' => $this->builder->getBlocks($block->section)])
            : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    public function reorderBlocks(Request $request): JsonResponse
    {
        $section = ThemeSection::find($request['section_id']);
        if (!$section) {
            return $this->fail(translate('section_not_found'));
        }

        $ids = $request->get('order', []);
        $done = $this->builder->reorderBlocks($section, is_array($ids) ? $ids : []);

        return $done
            ? $this->ok(['blocks' => $this->builder->getBlocks($section)])
            : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    public function duplicateBlock(Request $request): JsonResponse
    {
        $block = ThemeBlock::find($request['block_id']);
        if (!$block) {
            return $this->fail(translate('block_not_found'));
        }

        $copy = $this->builder->duplicateBlock($block);

        return $copy
            ? $this->ok(['id' => $copy->id, 'blocks' => $this->builder->getBlocks($block->section)])
            : $this->fail(translate('this_block_could_not_be_duplicated'));
    }

    public function deleteBlock(Request $request): JsonResponse
    {
        $block = ThemeBlock::find($request['block_id']);
        if (!$block) {
            return $this->fail(translate('block_not_found'));
        }

        $section = $block->section;
        $done = $this->builder->deleteBlock($block);

        return $done
            ? $this->ok(['blocks' => $section ? $this->builder->getBlocks($section) : []])
            : $this->fail(translate('published_versions_cannot_be_edited_duplicate_it_to_a_draft_first'));
    }

    /**
     * Upload a picture or a film straight from the builder's own field.
     *
     * Reuses ThemeAssetService, which sniffs the real MIME with finfo, generates the filename and
     * fixes the directory — the builder adds no new upload surface of its own.
     */
    public function uploadMedia(Request $request): JsonResponse
    {
        if (config('app.mode') == 'demo') {
            return $this->fail(translate('you_can_not_update_this_on_demo_mode'));
        }
        if (!app(ThemePermissionService::class)->canEdit()) {
            return $this->fail(translate('you_do_not_have_permission_to_edit_a_theme'));
        }

        $theme = $this->resolveThemeFor($request);
        if (!$theme) {
            return $this->fail(translate('theme_not_found'));
        }

        $film = $request->file('film');
        $file = $film ?? $request->file('image');
        if (!$file) {
            return $this->fail(translate('no_file_was_uploaded'));
        }

        $result = $film === null
            ? $this->assets->upload($theme, $file, $request->get('label'), auth('admin')->id())
            : $this->assets->uploadFilm(theme: $theme, file: $film, label: $request->get('label'), adminId: auth('admin')->id());

        return $result['asset']
            ? $this->ok($this->media->described($result['asset']))
            : $this->fail(translate($result['error'] ?? 'the_upload_failed'));
    }

    /** Images already uploaded for this theme — the builder's "choose from library" picker. */
    public function mediaLibrary(Request $request): JsonResponse
    {
        $theme = $this->resolveThemeFor($request);
        if (!$theme) {
            return $this->ok(['items' => [], 'more' => false]);
        }
        $words = mb_substr(trim((string) $request->string('search')), 0, 120);
        if ($request->input('shelf') === 'ready') {
            return $this->ok(['items' => ReadyPictures::shelf(words: $words, inArabic: StarterContent::isArabic(getDefaultLanguage())), 'more' => false]);
        }

        return $this->ok($this->media->library(
            theme: $theme,
            search: $words,
            page: $request->integer('page', 1),
            kind: $request->input('shelf') === 'films' ? ThemeAssetService::FILM : ThemeAssetService::PICTURE,
        ));
    }

    /**
     * Delete an image from the theme's library (builder-side, JSON).
     *
     * The management screen already had a delete, but it redirects — the builder needs an answer
     * it can act on without leaving the editor. A picture some section, card or look still shows is not
     * deleted: its file is what those pages draw, the published one included.
     */
    public function deleteMedia(Request $request): JsonResponse
    {
        if (config('app.mode') == 'demo') {
            return $this->fail(translate('you_can_not_update_this_on_demo_mode'));
        }
        if (!app(ThemePermissionService::class)->canEdit()) {
            return $this->fail(translate('you_do_not_have_permission_to_edit_a_theme'));
        }

        $asset = ThemeAsset::find($request['id']);
        if (!$asset) {
            return $this->fail(translate('the_image_was_not_found'));
        }

        $reason = $this->media->reasonToKeep($asset);

        return $reason === null && $this->media->remove($asset) ? $this->ok() : $this->fail(translate($reason ?? 'could_not_save_try_again'));
    }

    /**
     * Turn a chosen destination into the URL the field stores.
     *
     * Composed on the server rather than in the browser so there is one definition of what "the
     * category page" means — the same one {@see ActionResolver} reads back. A second copy in
     * JavaScript would drift the first time a route changed, and the symptom would be a link that
     * works on the web and opens the wrong screen on a phone.
     */
    public function composeLink(Request $request): JsonResponse
    {
        $url = app(LinkComposer::class)->compose(
            (string) ($request['kind'] ?? 'none'),
            $request['reference'] ?? null,
        );

        return $this->ok(['url' => $url ?? '']);
    }

    /**
     * Everything the destination control needs, for whichever fields on this form are links.
     *
     * The kinds and collections are constant and small enough to travel with the form rather than
     * cost a second request. `current` is the important half: a link already stored has to come
     * back as the choice that produced it — a control that reset to "nothing" every time a merchant
     * opened a section would quietly wipe working links on the next save.
     *
     * @param  array<string, array<string, mixed>>  $schema
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function linkContext(array $schema, array $settings): array
    {
        $fields = array_keys(array_filter($schema, static fn (array $field) => ($field['type'] ?? null) === 'link'));

        if ($fields === []) {
            return [];
        }

        $composer = app(LinkComposer::class);

        return [
            'kinds' => [
                ['value' => 'none',       'label' => translate('no_link')],
                ['value' => 'product',    'label' => translate('product'),    'resource' => 'product'],
                ['value' => 'category',   'label' => translate('category'),   'resource' => 'category'],
                ['value' => 'brand',      'label' => translate('brand'),      'resource' => 'brand'],
                ['value' => 'vendor',     'label' => translate('vendor'),     'resource' => 'shop'],
                ['value' => 'campaign',   'label' => translate('flash_deal'), 'resource' => 'flash_deal'],
                ['value' => 'collection', 'label' => translate('a_list_page')],
                ['value' => 'page',       'label' => translate('a_page_you_composed'), 'resource' => 'experience_page'],
                ['value' => 'search',     'label' => translate('search_results')],
                ['value' => 'cart',       'label' => translate('cart')],
                ['value' => 'wishlist',   'label' => translate('wishlist')],
                ['value' => 'url',        'label' => translate('another_address')],
            ],
            'collections' => array_map(
                static fn (string $name) => ['value' => $name, 'label' => translate($name)],
                array_keys(LinkComposer::COLLECTIONS),
            ),
            'current' => array_combine(
                $fields,
                array_map(
                    static fn (string $field) => $composer->describe($settings[$field] ?? null),
                    $fields,
                ),
            ),
        ];
    }

    private function resolveThemeFor(Request $request): ?Theme
    {
        $version = ThemeVersion::find($request['version_id']);
        if ($version?->theme) {
            return $version->theme;
        }

        return $this->themes->activeTheme();
    }

    /**
     * What still stands between this draft and the live storefront.
     *
     * Composing sections changes nothing for customers until the theme is ACTIVE and a version is
     * PUBLISHED — the single most common reason a merchant reports "the look did not change" or
     * "my colours were not applied". The builder turns this into a visible checklist with the
     * matching one-click action instead of leaving it to the documentation.
     *
     * @return array{active:bool, published:bool, live:bool, sections:int}
     */
    private function goLiveState(ThemeVersion $version): array
    {
        $publishedId = $version->theme?->versions()->where('status', ThemeVersion::STATUS_PUBLISHED)->value('id');

        return [
            'active'    => (bool) $version->theme?->is_active,
            'published' => $publishedId !== null,
            'live'      => (bool) $version->theme?->is_active && $publishedId !== null,
            'sections'  => ThemeSection::where('theme_version_id', $version->id)->count(),
        ];
    }

    /**
     * Published dashboard banners a COMPOSED home would silently drop.
     *
     * A themed home replaces the built-in page wholesale — including the Main Banner slider and
     * the other built-in banner slots. When the draft has home sections but none renders a banner
     * type that has published rows, the merchant's banners vanish without explanation ('they do
     * not show as a slider'). This names each dropped type so the builder can warn and offer the
     * one-click fix.
     *
     * @return array<int, array{type:string,label:string,count:int}>
     */
    private function bannerGaps(ThemeVersion $version, string $page): array
    {
        if ($page !== 'home') {
            return [];
        }

        try {
            $sections = \App\Models\ThemeSection::where('theme_version_id', $version->id)
                ->where('page', 'home')->where('is_visible', true)->get();

            if ($sections->isEmpty()) {
                return []; // built-in home renders — every slot still works
            }

            $covered = function (string $type) use ($sections): bool {
                foreach ($sections as $section) {
                    if ($section->type === 'store_banner' && ($section->settings['banner_type'] ?? null) === $type) {
                        return true;
                    }
                    // A hero section fills the top-slider role, so no nagging about Main Banner.
                    if ($type === 'Main Banner' && $section->type === 'hero_banner') {
                        return true;
                    }
                }
                return false;
            };

            $homeSlotTypes = [
                'Main Banner'             => translate('main_Banner'),
                'Main Section Banner'     => translate('main_Section_Banner'),
                'Home Promo Banner'       => translate('home_Promo_Banner'),
                'Category Section Banner' => translate('category_Section_Banner'),
            ];

            $counts = \App\Models\Banner::query()
                ->where('theme', theme_root_path())
                ->where('published', 1)
                ->whereIn('banner_type', array_keys($homeSlotTypes))
                ->selectRaw('banner_type, COUNT(*) AS total')
                ->groupBy('banner_type')
                ->pluck('total', 'banner_type');

            $gaps = [];
            foreach ($homeSlotTypes as $type => $label) {
                $count = (int) ($counts[$type] ?? 0);
                if ($count > 0 && !$covered($type)) {
                    $gaps[] = ['type' => $type, 'label' => $label, 'count' => $count];
                }
            }
            return $gaps;
        } catch (\Throwable $exception) {
            report($exception);
            return [];
        }
    }

    /** type => translated label, for every block type a section accepts. */
    private function blockLabelMap(string $sectionType): array
    {
        $labels = [];
        foreach ($this->registry->blockTypesFor($sectionType) as $blockType) {
            $labels[$blockType] = translate($this->registry->types()[$sectionType]['block_labels'][$blockType] ?? $this->registry->blockTypes()[$blockType]['label'] ?? $blockType);
        }

        return $labels;
    }

    /**
     * The draft the builder opens on: the newest one of the selected storefront's theme, created from its published version when it has none (F-15).
     */
    private function resolveEditableDraft(?Request $request = null): ?ThemeVersion
    {
        $theme = $this->selection->theme(request: $request);
        if ($theme === null) {
            return null;
        }

        $draft = $this->draftOf($theme->id);
        $published = $draft === null ? $this->themes->versionToEditFrom(theme: $theme) : null;

        return $draft ?? ($published === null ? null : $this->themeManager->createDraftFrom($published));
    }

    private function draftOf(int|string $themeId): ?ThemeVersion
    {
        return ThemeVersion::where('theme_id', $themeId)->where('status', ThemeVersion::STATUS_DRAFT)->latest('id')->first();
    }

    private function ok(array $data = []): JsonResponse
    {
        return response()->json(['status' => 'success'] + $data);
    }

    private function fail(string $message): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message], 422);
    }
    /**
     * Preview a DRAFT on the real storefront (Phase 1.2 draft -> preview -> publish).
     *
     * The version id is stored in the ADMIN SESSION, not the URL: a ?preview_version=N link could be
     * shared or crawled, exposing an unpublished design to customers and to search engines. The
     * renderer additionally requires an authenticated admin, so the preview cannot leak even if the
     * session cookie were replayed by a guest.
     */
    public function startPreview(Request $request): RedirectResponse
    {
        $version = ThemeVersion::find($request['version_id']);
        if (!$version) {
            ToastMagic::error(translate('theme_version_not_found') . '!');
            return back();
        }

        app(StorefrontThemeRenderer::class)->startPreviewing(version: $version);
        ToastMagic::success(translate('previewing_draft_on_the_storefront') . ' #' . $version->id);

        return redirect(app(StorefrontThemeResolver::class)->previewAddressOf($version));
    }

    /**
     * A link that shows this draft on any device, without an admin session.
     *
     * The builder's phone frame is a browser drawing an approximation; whether the artwork crops
     * right, whether the Arabic wraps, whether the rail is reachable with a thumb are questions
     * only a real phone answers. The link carries a signed, expiring token rather than a version
     * id, so it can be scanned off the screen and cannot be edited into somebody else's draft.
     */
    public function previewLink(Request $request): JsonResponse
    {
        // The token confers exactly the access this screen already grants — reading an unpublished
        // version — so it is gated on the same permission rather than on merely being an admin.
        if (!app(ThemePermissionService::class)->canView()) {
            return $this->fail(translate('you_do_not_have_permission_to_view_a_theme'));
        }

        $version = ThemeVersion::find($request['version_id']);

        if (!$version) {
            return response()->json(['status' => 'error', 'message' => translate('theme_version_not_found')], 404);
        }

        $minutes = (int) ($request['minutes'] ?? ThemePreviewToken::DEFAULT_MINUTES);
        $tokens = app(ThemePreviewToken::class);

        $url = Uri::of(app(StorefrontThemeResolver::class)->previewAddressOf($version))
            ->withQuery([StorefrontThemeRenderer::PREVIEW_TOKEN_KEY => $tokens->mint($version, $minutes)])
            ->value();

        return response()->json([
            'status'     => 'success',
            'url'        => $url,
            'expires_in' => $tokens->expiresIn($minutes),
            // Rendered server-side with the shop's own dependency-free encoder — the same one the
            // campaign posters use — so the builder needs no script to draw it.
            'qr'         => app(\App\Services\Analytics\Support\QrCode::class)->svg($url, 200),
        ]);
    }

    /** Back to the list of the themes: the editor itself starts the preview of the draft it opens. */
    public function stopPreview(): RedirectResponse
    {
        app(StorefrontThemeRenderer::class)->stopPreviewing();
        ToastMagic::success(translate('preview_ended'));

        return redirect()->route('admin.theme.index');
    }

}
