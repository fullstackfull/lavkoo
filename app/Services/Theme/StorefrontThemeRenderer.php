<?php

namespace App\Services\Theme;

use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Commerce\SegmentResolver;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\Components\ContainerAreas;
use App\Services\Theme\Components\SettingVersions;
use App\Services\Theme\Experience\ExperienceContract;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves what the storefront should render for a page from the ACTIVE theme's PUBLISHED version
 * (Phase 1.1 → storefront).
 *
 * This is the compatibility shim that makes the whole theme system safe to ship: it only returns
 * sections when an active theme has a published version with visible sections for that page.
 * Otherwise it returns null, and the caller keeps rendering the existing hardcoded blades exactly
 * as today. Nothing about the current storefront changes until a merchant publishes a theme.
 *
 * Responsive settings are resolved per breakpoint (`key`, `key_tablet`, `key_mobile`) so a section
 * can differ across devices without the storefront knowing the naming convention.
 */
class StorefrontThemeRenderer
{
    public const CACHE_KEY_PREFIX = 'storefront_theme_page_';
    private const APPS_KEY_PART = 'apps_';
    public const GLOBAL_SETTINGS_CACHE_KEY = 'storefront_theme_global_settings';
    private const CACHE_TTL = 600; // seconds
    private const LOOK = 'theme.look';

    public function __construct(
        private readonly SectionRegistry $registry,
        // Defaulted (PHP 8.1 new-in-initializers) so every existing construction — tests
        // included — keeps working; the container still injects a shared instance in normal boot.
        private readonly SectionVisibility $visibility = new SectionVisibility(),
        private readonly ComponentCapabilityRegistry $capabilities = new ComponentCapabilityRegistry(),
    ) {
    }

    /**
     * Sections to render for a page, or NULL when the storefront should fall back to its existing
     * templates (no active theme / nothing published / no visible sections).
     *
     * @return array<int, array{type:string, settings:array, blocks:array}>|null
     */
    /**
     * Session key holding the theme version an admin is previewing.
     *
     * Preview is session-scoped and admin-gated rather than taking a version id from the URL: a
     * ?preview_version=N would be guessable, shareable and crawlable, which would expose an
     * unpublished design to customers and to search engines.
     */
    public const PREVIEW_SESSION_KEY = 'theme_preview_version_id';

    /** The versions this session opened, so that each window of the editor goes on showing its own: the address names one of them, and nothing else. */
    private const PREVIEWS_OPENED_KEY = 'theme_preview_versions_opened';

    public const PREVIEW_VERSION_KEY = 'studio_version';

    private const PREVIEWS_KEPT = 12;

    /**
     * Query parameter carrying a SIGNED preview token.
     *
     * This is the one way a preview may travel in a URL, and it answers each of the objections
     * above rather than ignoring them: the token is an HMAC over a version id and an expiry, so it
     * cannot be guessed or edited into another version, it stops working on its own, and
     * {@see \App\Http\Middleware\NoIndexThemePreview} marks any response carrying one noindex.
     *
     * It exists because the session cannot leave the browser the admin is signed in to, and the
     * question a merchant actually has — does this look right on a phone — can only be answered on
     * the phone.
     */
    public const PREVIEW_TOKEN_KEY = 'theme_preview';

    /** In a preview, `customer_app` leaves the sections and the values the app is sent. They are still drawn by the website, which is what the editor says beside it. */
    public const PREVIEW_SURFACE_KEY = 'studio_surface';

    /**
     * The page as a surface is served it. The website asks for its own; the apps' older address `theme/sections` asks for the apps' (f:71), which
     * is the same page, from the same cache entry, unless the two were published apart.
     */
    public function sectionsFor(string $page, string $channel = ThemeVersion::CHANNEL_WEB): ?array
    {
        if (!$this->tablesReady()) {
            return null;
        }

        // Draft preview: only for an authenticated admin, and never cached, so a preview can never
        // leak into what customers are served.
        $previewVersionId = $this->activePreviewVersionId();
        if ($previewVersionId !== null) {
            try {
                $showsTheApp = request()->query(self::PREVIEW_SURFACE_KEY) === Channel::CUSTOMER_APP;

                return $this->runnable(
                    app(ComponentSamples::class)->requested(request: request(), page: $page) ?? $this->buildSections($previewVersionId, $page),
                    $page,
                    forApp: $showsTheApp,
                    viewer: $this->visitor(page: $page, platform: $showsTheApp ? ViewerContext::PLATFORM_APP : ViewerContext::PLATFORM_WEB),
                );
            } catch (\Throwable) {
                return null;
            }
        }

        return $this->publishedSectionsFor(page: $page, channel: $channel, viewer: $this->visitor(page: $page));
    }

    /**
     * The sections of one type a shopper is shown on the website now, on whichever page they stand. What an administrator previews is not
     * among them. The shopper is named by the caller, because a basket is also priced where nobody is signed in.
     *
     * @param int|null $customerId a registered customer, null for a guest
     * @return list<array<string, mixed>>
     */
    public function publishedSectionsOfType(string $type, ?int $customerId): array
    {
        if (!$this->tablesReady()) {
            return [];
        }

        $viewer = $this->viewerNamed(customerId: $customerId);

        return collect($this->pagesOfTheWebsiteWith(type: $type))
            ->flatMap(fn (string $page): array => $this->publishedSectionsFor(page: $page, channel: ThemeVersion::CHANNEL_WEB, viewer: $viewer, customerId: $customerId) ?? [])
            ->where('type', $type)
            ->values()
            ->all();
    }

    /** @return list<string> the pages of the published version that hold a section of this type and that the website serves */
    private function pagesOfTheWebsiteWith(string $type): array
    {
        $version = $this->versionServedToTheWeb();
        if ($version === null) {
            return [];
        }

        $served = ['home', ...app(ExperiencePageService::class)->servableSlugs($version->theme_id, Channel::WEB)];

        return ThemeSection::query()
            ->where('theme_version_id', $version->id)
            ->where('type', $type)
            ->where('is_visible', true)
            ->whereIn('page', $served)
            ->distinct()
            ->pluck('page')
            ->all();
    }

    private function publishedSectionsFor(string $page, string $channel, ViewerContext $viewer, ?int $customerId = null): ?array
    {
        try {
            // Wrapped in an array so the common "nothing published" result is cached
            // too: Cache::remember treats a bare null as a miss, and this runs several
            // times per storefront render (once per page area, plus the banner
            // hand-off), each miss costing a version lookup.
            $cached = Cache::remember(StorefrontContext::current()->scopedCacheKey(self::CACHE_KEY_PREFIX . $this->copyOf(page: $page, channel: $channel)), self::CACHE_TTL, function () use ($page, $channel) {
                $themes = app(StorefrontThemeResolver::class);
                $version = $channel === ThemeVersion::CHANNEL_APP ? $themes->versionServedToTheApps() : $themes->versionServedToTheWeb();

                return ['sections' => $version ? $this->buildSections($version->id, $page) : null];
            });

            // Scheduling and audience targeting are applied to the CACHED structure, never inside
            // the cache: a campaign that opens at 09:00 would otherwise open up to a TTL late, and
            // a guest and a signed-in customer would share whichever of them warmed the entry.
            // What is cached is the shape of the page; what varies per request is who may see it.
            return $this->runnable($cached['sections'] ?? null, $page, forApp: $channel === ThemeVersion::CHANNEL_APP, viewer: $viewer, customerId: $customerId);
        } catch (\Throwable) {
            // A theme problem must never take the storefront down.
            return null;
        }
    }

    /**
     * The sections that actually run right now, for the visitor making this request.
     *
     * @param  array<int, array<string, mixed>>|null  $sections
     * @return array<int, array<string, mixed>>|null
     */
    private function runnable(?array $sections, string $page, bool $forApp, ViewerContext $viewer, ?int $customerId = null): ?array
    {
        if ($sections === null) {
            return null;
        }

        $runnable = array_values(array_filter(
            $sections,
            fn (array $section) => $this->visibility->passes($section, $viewer) && ($viewer->platform === ViewerContext::PLATFORM_WEB || $this->capabilities->isAppSafe((string) $section['type'])),
        ));

        // Experiment assignments for this viewer (Phase 3.5) — empty means control everywhere,
        // which is also the answer to every failure (§48).
        try {
            $assignments = app(\App\Services\Commerce\ExperimentResolver::class)
                ->assignmentsFor($page, $customerId === null ? $this->webExperimentSubject() : self::subjectOf($customerId));
        } catch (\Throwable) {
            $assignments = [];
        }

        // The experiment patch lands FIRST, then the language folds — a variant can carry its
        // own per-locale text, and no override key can ride a patch past the collapse. Done here,
        // once per request, so no partial ever meets a `title_ar` key.
        $experiments = app(\App\Services\Commerce\ExperimentResolver::class);
        $runnable = array_values(array_filter(array_map(function (array $section) use ($viewer, $assignments, $experiments, $forApp): ?array {
            [$section['settings'], $section['experiment']] = $experiments
                ->patch($section['uuid'] ?? null, $section['settings'] ?? [], $assignments);

            $section['settings'] = LocalisedSettings::collapse(
                $section['settings'],
                $viewer->locale,
                $this->registry->localeOverrideKeys((string) ($section['type'] ?? '')),
            );
            // The app is a phone, and there the page would fall back to a phone's own number of columns.
            $onThePhone = $forApp && !empty($section['settings']['columns_' . SettingVersions::APP]) ? ['columns_' . SettingVersions::MOBILE => null] : [];
            $section['settings'] = SettingVersions::fold(
                settings: $section['settings'] + $onThePhone,
                schema: $this->registry->schemaFor((string) ($section['type'] ?? '')),
                market: static fn (): ?string => StorefrontContext::current()->storefront,
                app: $forApp,
            );
            $settings = $viewer->subject === null ? $section['settings'] : $viewer->subject->fill(type: (string) ($section['type'] ?? ''), settings: $section['settings']);
            if ($settings === null) {
                return null;
            }
            $section['settings'] = $settings;
            $section['blocks'] = array_map(function (array $block) use ($viewer, $forApp) {
                $block['settings'] = LocalisedSettings::collapse(
                    $block['settings'] ?? [],
                    $viewer->locale,
                    $this->registry->blockLocaleOverrideKeys((string) ($block['type'] ?? '')),
                );
                $block['settings'] = SettingVersions::fold(
                    settings: $block['settings'],
                    schema: $this->registry->blockSchemaFor((string) ($block['type'] ?? '')),
                    market: static fn (): ?string => StorefrontContext::current()->storefront,
                    app: $forApp,
                );

                return $block;
            }, $section['blocks'] ?? []);

            return $section;
        }, $runnable)));

        // Campaign overlay (§33): live campaign overrides dress the page per request, on top of
        // the cached base — so a campaign opens and closes on time, and the base page is never
        // written. Any failure here serves the base page unchanged (§37).
        try {
            $campaigns = app(\App\Services\Commerce\CampaignResolver::class);
            // A component looked at alone in the editor stands alone: a campaign that runs today would push it out of sight.
            $overrides = ComponentSamples::isASample($runnable[0] ?? []) ? [] : $campaigns->overridesFor($page);

            if ($overrides !== []) {
                $registry = $this->registry;
                $runnable = $campaigns->splice(
                    $runnable,
                    $overrides,
                    fn (array $section, int $campaignId) => !isset($registry->types()[$section['type'] ?? ''])
                        ? null
                        : [
                        'id'         => null,
                        'uuid'       => 'campaign-' . $campaignId . '-' . $section['type'],
                        'type'       => $section['type'],
                        'is_visible' => true,
                        'starts_at'  => null, 'ends_at' => null,
                        'platforms'  => null, 'audience' => null,
                        'settings'   => LocalisedSettings::collapse(
                            $registry->normalizeSettings($section['type'], $section['settings'] ?? []),
                            $viewer->locale,
                            $registry->localeOverrideKeys($section['type']),
                        ),
                        'blocks'     => array_map(fn (array $block) => [
                            'id'       => null,
                            'type'     => $block['type'],
                            'settings' => LocalisedSettings::collapse(
                                $registry->normalizeBlockSettings($block['type'], $block['settings'] ?? []),
                                $viewer->locale,
                                $registry->blockLocaleOverrideKeys($block['type']),
                            ),
                        ], $section['blocks'] ?? []),
                    ],
                    fn (array $section) => $section['type'] ?? null,
                );
            }
        } catch (\Throwable) {
            // The base page is the answer whenever the overlay cannot be.
        }

        if (!$forApp) {
            $runnable = array_map($this->withItsLinksInThisMarket(...), $runnable);
        }

        // An empty result means the same thing as no theme: keep the storefront's own templates,
        // rather than publishing a page whose every section happens to be out of schedule.
        return $runnable === [] ? null : $runnable;
    }

    /** The section with the links its merchant wrote, its own and those of its blocks, as the page of this market prints them. */
    private function withItsLinksInThisMarket(array $section): array
    {
        $prefix = app(StorefrontPathPrefix::class);
        $within = static function (array $settings, array $schema) use ($prefix): array {
            foreach ($schema as $key => $field) {
                if (($field['type'] ?? null) === 'link' && is_string($settings[$key] ?? null)) {
                    $settings[$key] = $prefix->linkOnThisPage(link: $settings[$key]);
                }
            }

            return $settings;
        };

        return [
            ...$section,
            'settings' => $within($section['settings'], $this->registry->schemaFor((string) ($section['type'] ?? ''))),
            'blocks' => array_map(fn (array $block): array => [
                ...$block,
                'settings' => $within($block['settings'], $this->registry->blockSchemaFor((string) ($block['type'] ?? ''))),
            ], $section['blocks']),
        ];
    }

    /** Whoever makes this request, as the sections are filtered for them. */
    private function visitor(string $page, string $platform = ViewerContext::PLATFORM_WEB): ViewerContext
    {
        return new ViewerContext(
            platform: $platform,
            // One response serves every width on the web, so breakpoint hiding stays a CSS
            // concern; only rules that cannot be expressed in CSS are decided here.
            device: ViewerContext::DEVICE_DESKTOP,
            // Guarded because this also runs from the console and from early-boot paths where no
            // session guard is resolvable. A viewer we cannot identify is a guest, which is the
            // narrower audience and therefore the safe assumption.
            authenticated: $this->customerIsSignedIn(),
            locale: $this->visitorLanguage(),
            segments: $this->viewerSegments(),
            subject: PageSubject::ofRequest(request: request(), page: $page),
        );
    }

    private function viewerNamed(?int $customerId): ViewerContext
    {
        return new ViewerContext(
            authenticated: $customerId !== null,
            locale: $this->visitorLanguage(),
            segments: $this->segmentsOf($customerId),
        );
    }

    /**
     * The shop's own code for the visitor's language, which is what the overrides are written under. Laravel's locale is not it on the
     * website: it stays the installation's until the first translate(), and then reads `ar` for `sa`. Where the list of languages cannot be
     * read the page is still drawn, in its base texts.
     */
    private function visitorLanguage(): string
    {
        try {
            return getDefaultLanguage();
        } catch (\Throwable) {
            return app()->getLocale();
        }
    }

    private function customerIsSignedIn(): bool
    {
        // Both guards, because this renderer serves the storefront (session guard) AND the
        // legacy /theme/sections API (token guard): checking only the session left signed-in
        // app users looking like guests on that endpoint, hiding customer-only sections.
        try {
            return auth('customer')->check() || auth('api')->check();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The identity experiments bucket this web viewer by — the same rule ViewerContext applies
     * for the API: customer id first, the analytics visitor cookie otherwise, control when
     * neither resolves.
     */
    private function webExperimentSubject(): ?string
    {
        try {
            $customerId = auth('customer')->id() ?: auth('api')->id();
            if ($customerId) {
                return self::subjectOf((int) $customerId);
            }

            $visitorId = app(\App\Services\Analytics\VisitorContext::class)->visitorId(request());

            return $visitorId !== null ? 'v' . $visitorId : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The signed-in customer's segments, or none — resolution failing costs the personalised
     * sections, never the page (§44). Both guards, for the same reason as customerIsSignedIn().
     *
     * @return array<int, string>
     */
    private function viewerSegments(): array
    {
        try {
            return $this->segmentsOf((int) (auth('customer')->id() ?: auth('api')->id()) ?: null);
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<int, string> */
    private function segmentsOf(?int $customerId): array
    {
        try {
            return $customerId === null ? [] : app(SegmentResolver::class)->segmentsFor($customerId);
        } catch (\Throwable) {
            return [];
        }
    }

    /** What an experiment tells a registered customer apart by. */
    private static function subjectOf(int $customerId): string
    {
        return 'c' . $customerId;
    }

    /**
     * Whether the published theme already renders a dashboard banner type as one of its own
     * sections on the given page. The storefront's built-in slots for those banners stand down
     * when it does, so a merchant who places the banners themselves in the builder — to control
     * where in the page order they sit — does not get them twice.
     */
    public function pageSectionsRenderBannerType(string $page, string $bannerType): bool
    {
        foreach ($this->sectionsFor($page) ?? [] as $section) {
            // A section has two independent hide switches: the structure panel's
            // is_visible column (already filtered out upstream) and the settings
            // panel's `visible` toggle. Standing the built-in slot down for a section
            // the merchant has hidden would make the banners disappear entirely.
            if (($section['settings']['visible'] ?? true) === false) {
                continue;
            }

            if (($section['type'] ?? null) === 'store_banner'
                && ($section['settings']['banner_type'] ?? null) === $bannerType) {
                return true;
            }
        }

        return false;
    }

    /** Effective global settings (branding/colors/typography/layout) of the published version. */
    public function globalSettings(ThemeManager $manager): array
    {
        if (!$this->tablesReady()) {
            return $manager->defaultSettings();
        }

        try {
            return $manager->resolveSettings($this->versionServedToTheWeb());
        } catch (\Throwable) {
            return $manager->defaultSettings();
        }
    }

    /**
     * What the storefront `<head>` draws every page from: the settings of the published version, or the look as it ships where nothing is published yet.
     * Null only where the theme tables do not exist.
     */
    public function publishedGlobalSettings(ThemeManager $manager): ?array
    {
        if (!$this->tablesReady()) {
            return null;
        }

        try {
            // Draft preview: for an authenticated admin previewing a draft, resolve THAT version's
            // settings (never cached) so the visual builder's live preview shows draft colours/typography
            // together with its draft sections. Guests and normal requests are unaffected.
            $previewVersionId = $this->activePreviewVersionId();
            if ($previewVersionId !== null) {
                $version = ThemeVersion::find($previewVersionId);
                return $version ? $manager->resolveSettings($version) : null;
            }

            // Cached like sectionsFor(): this runs in the storefront <head> on EVERY request, so an
            // uncached version lookup would hit the DB per page even with nothing published.
            $cached = Cache::remember(StorefrontContext::current()->scopedCacheKey(self::GLOBAL_SETTINGS_CACHE_KEY), self::CACHE_TTL, function () use ($manager) {
                $version = $this->versionServedToTheWeb();

                return ['settings' => $manager->resolveSettings($version)];
            });

            $settings = $cached['settings'] ?? null;
            // A copy kept by the release before this one knows nothing of a value that came with this one.
            if (is_array($settings['experience'] ?? null)) {
                $settings['experience'] = array_replace_recursive(ExperienceContract::defaults(), $settings['experience']);
            }

            return $settings;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The look the pages of this request are drawn by, null where they are drawn by none. A page asks once for every price and every card on it, so the answer is
     * kept with the request.
     *
     * @return array<string, array<string, mixed>>|null
     */
    public function look(): ?array
    {
        $request = request();
        if (!$request->attributes->has(self::LOOK)) {
            $request->attributes->set(self::LOOK, $this->publishedGlobalSettings(app(ThemeManager::class))['experience'] ?? null);
        }

        return $request->attributes->get(self::LOOK);
    }

    public function drawsALook(): bool
    {
        return $this->look() !== null;
    }

    /**
     * Resolve a setting for a breakpoint, falling back to the base value.
     * $breakpoint: desktop | tablet | mobile
     */
    public function responsiveValue(array $settings, string $key, string $breakpoint = 'desktop'): mixed
    {
        if ($breakpoint !== 'desktop') {
            $scoped = $key . '_' . $breakpoint;
            if (array_key_exists($scoped, $settings) && $settings[$scoped] !== null && $settings[$scoped] !== '') {
                return $settings[$scoped];
            }
        }
        return $settings[$key] ?? null;
    }

    /**
     * Drop the cached structure for every page — call after publishing. For the storefronts given only (F-02), or for every storefront when none is given, as it always was.
     *
     * @param list<string>|null $storefronts
     */
    public function flush(array $pages = ['home', 'header', 'footer'], ?array $storefronts = null, ?string $channel = null): void
    {
        // Custom pages are cached under the same prefix by their own slugs; a publish that only
        // flushed the three built-ins left every composed page stale for a full TTL.
        try {
            if (Schema::hasTable('experience_pages')) {
                $pages = array_unique([...$pages, ...\App\Models\ExperiencePage::query()->pluck('slug')->all()]);
            }
        } catch (\Throwable) {
            // The built-ins still flush.
        }
        $pages = [...$pages, ...ShopScreens::slugs()];

        $keysOf = static fn (string $key): array => $storefronts === null ? StorefrontContext::keysForEveryStorefront($key) : StorefrontContext::keysForStorefronts(countries: $storefronts, key: $key);

        $surfaces = $channel === null ? ThemeVersion::CHANNELS : [$channel];
        foreach ($pages as $page) {
            foreach (array_unique(array_map(fn (string $surface): string => $this->copyOf(page: $page, channel: $surface), $surfaces)) as $copy) {
                foreach ($keysOf(self::CACHE_KEY_PREFIX . $copy) as $key) {
                    Cache::forget($key);
                }
            }
        }
        if ($channel === ThemeVersion::CHANNEL_APP) {
            return;
        }
        foreach ($keysOf(self::GLOBAL_SETTINGS_CACHE_KEY) as $key) {
            Cache::forget($key);
        }
    }

    /** What names a page's copy behind the prefix. The apps' copy has a key of its own only while the two surfaces may be published apart. */
    private function copyOf(string $page, string $channel): string
    {
        $appsAlone = $channel === ThemeVersion::CHANNEL_APP && app(StorefrontThemeResolver::class)->publishesEachSurfaceApart();

        return ($appsAlone ? self::APPS_KEY_PART : '') . $page;
    }

    /** Shared section builder used by both the published path and draft preview. */
    private function buildSections(int $versionId, string $page): ?array
    {
        $sections = ThemeSection::with('blocks')
            ->where('theme_version_id', $versionId)
            ->where('page', $page)
            ->where('is_visible', true)
            ->orderBy('sort_order')
            ->get();

        if ($sections->isEmpty()) {
            return null; // nothing configured -> keep the existing storefront
        }

        return $sections->map(fn (ThemeSection $section) => [
            // The id travels to the storefront as a data attribute so the visual builder can map a
            // click in its preview iframe back to the section in its structure panel.
            'id'       => $section->id,
            'uuid'     => $section->uuid,
            'type'     => $section->type,
            // Delivery rules travel with the section so the post-cache filter can apply them
            // without a second query on a page a customer is waiting for.
            'is_visible' => true,
            'starts_at'  => $section->starts_at,
            'ends_at'    => $section->ends_at,
            'platforms'  => $section->platforms,
            'audience'   => $section->audience,
            // Without this key the channel rule was inert on this path too.
            'channels'   => $section->channels ?? null,
            'settings' => $this->registry->normalizeSettings($section->type, $section->settings ?? []),
            'blocks'   => ContainerAreas::visibleBlocks(section: $section)
                ->map(fn ($block) => [
                    'id'       => $block->id,
                    'type'     => $block->type,
                    // Normalized like sections: a block's settings reach the storefront coerced to
                    // their declared types, so a stale or hand-imported value cannot reach a view raw.
                    'settings' => $this->registry->normalizeBlockSettings($block->type, $block->settings ?? []),
                ])
                ->values()->all(),
        ])->all();
    }

    /**
     * The version being previewed: an admin's own session, or a signed token on the URL.
     *
     * Checked in that order because the session is the cheaper answer and the one an admin
     * browsing their own storefront already has.
     */
    /** The version this request is shown instead of the published one: whoever is previewing sees the pages of its theme, those switched off and those of the app included. */
    public function versionPreviewed(): ?ThemeVersion
    {
        $versionId = $this->activePreviewVersionId();

        return $versionId === null ? null : ThemeVersion::query()->with('theme')->find($versionId);
    }

    /** Whether this request is drawing a draft, by a token on the URL or by the session of an admin. */
    public function isPreviewing(): bool
    {
        return $this->activePreviewVersionId() !== null;
    }

    public function startPreviewing(ThemeVersion $version): void
    {
        $this->letBeLookedAt(version: $version);
        session([self::PREVIEW_SESSION_KEY => $version->id]);
    }

    /** The version may be opened by an address that names it, and the ordinary address of the shop goes on showing what it showed. */
    public function letBeLookedAt(ThemeVersion $version): void
    {
        $opened = array_diff((array) session(self::PREVIEWS_OPENED_KEY, []), [$version->id]);
        session([self::PREVIEWS_OPENED_KEY => array_slice([...$opened, $version->id], -self::PREVIEWS_KEPT)]);
    }

    public function stopPreviewing(): void
    {
        session()->forget([self::PREVIEW_SESSION_KEY, self::PREVIEWS_OPENED_KEY]);
    }

    private function versionThisWindowShows(): int
    {
        $asked = (int) request()->query(self::PREVIEW_VERSION_KEY);

        return in_array($asked, (array) session(self::PREVIEWS_OPENED_KEY, []), true) ? $asked : (int) session(self::PREVIEW_SESSION_KEY);
    }

    private function activePreviewVersionId(): ?int
    {
        try {
            // Being signed in as an admin is not the same as being allowed to see an unpublished
            // version. The link endpoint already asks this question; asking it here instead of in
            // each controller makes it the answer for every way the key can be set — the builder
            // opening, the explicit Preview button, and whatever sets it next.
            $sessionVersionId = app(ThemePermissionService::class)->canView()
                ? $this->versionThisWindowShows()
                : 0;
            if ($sessionVersionId > 0) {
                // The id is taken on faith nowhere else: a merchant who discards the draft in
                // another tab leaves this key pointing at nothing, and an unchecked id turns the
                // builder frame into an empty page rather than the shop. Forgetting it here is what
                // ends the preview the moment there is nothing left to preview. A draft of another
                // storefront is ignored on this one, as a foreign token is, and kept for its own.
                $sessionVersion = ThemeVersion::query()->find($sessionVersionId);

                if ($sessionVersion === null) {
                    if ($sessionVersionId === (int) session(self::PREVIEW_SESSION_KEY)) {
                        session()->forget(self::PREVIEW_SESSION_KEY);
                    }
                } elseif (app(StorefrontThemeResolver::class)->mayPreview(version: $sessionVersion)) {
                    return $sessionVersionId;
                }
            }

            $token = request()?->query(self::PREVIEW_TOKEN_KEY);

            return app(ThemePreviewToken::class)->version(is_string($token) ? $token : null)?->id;
        } catch (\Throwable) {
            return null;
        }
    }

    /** F-02: the version the WEBSITE is serving, which is not the apps' while a redesign is live on one surface and not the other. */
    private function versionServedToTheWeb(): ?ThemeVersion
    {
        return app(StorefrontThemeResolver::class)->versionServedToTheWeb();
    }

    private function tablesReady(): bool
    {
        $tables = app(TablesOfTheShop::class);

        return $tables->has('themes') && $tables->has('theme_versions') && $tables->has('theme_sections');
    }
}
