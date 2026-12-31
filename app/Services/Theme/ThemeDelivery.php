<?php

namespace App\Services\Theme;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\ExperiencePage;
use App\Models\Review;
use App\Models\SocialMedia;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Profiles\ProfilesInTheApp;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\Components\ContainerAreas;
use App\Services\Theme\Components\SettingVersions;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\VendorSummaryService;
use App\Services\Wholesale\WholesaleBuyer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Blog\app\Models\Blog;

/**
 * The published theme, assembled for one client.
 *
 * The storefront renderer answers "what does THIS server draw"; this answers "what may THAT client
 * be sent" — and the difference is the whole compatibility story. Between the database and the
 * phone sit four filters, applied in this order because each is cheaper than the next:
 *
 *   1. published    only the active theme's published version, never a draft
 *   2. visible      the two hide switches, the schedule, and the platform/audience rules
 *   3. capability   the intersection of what the app ships and what this build reports
 *   4. shape        settings resolved for the client's breakpoint, images absolutized,
 *                   links turned into typed actions
 *
 * What is dropped at step 3 is not silently dropped: the payload names the types it withheld, so
 * an old build's thin home page is explainable from the response itself rather than from guesswork
 * about which version the shopper is running.
 *
 * Every result is versioned by a `revision` that only moves on publish and a `checksum` that only
 * moves when the delivered bytes change — which is what lets a client ask "anything new?" for the
 * price of a header instead of a download.
 */
class ThemeDelivery
{
    private const CACHE_PREFIX = 'theme_delivery_';
    private const CACHE_TTL = 600;

    /** What the compatibility report says about a section withheld from a channel that has no renderer behind it (the seller app today). */
    private const NO_RENDERER_FOR_CHANNEL = 'no_renderer_exists_for_this_channel';

    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly SectionDataResolver $resolver,
        private readonly SectionVisibility $visibility,
        private readonly ComponentCapabilityRegistry $capabilities,
        private readonly ActionResolver $actions,
        private readonly ThemeSourceMap $sources,
        private readonly SectionDestination $destinations,
        private readonly ThemeManager $manager,
    ) {
    }

    /**
     * Settings keys whose value is an image path a client with no origin must be able to fetch.
     * Mirrors ThemeSectionController's list, which this service now backs.
     */
    private const IMAGE_KEYS = ['image', 'image_2', 'image_3', 'image_mobile', 'background_image', 'logo', 'icon_image', 'after', 'poster', 'video'];

    /**
     * The cheap question: what is live, and is it what you already hold.
     *
     * Costs one indexed row and is cached, because every cold start and every resume of every
     * installed app asks it. `revision` 0 means nothing has ever been published — a client that
     * sees it renders its built-in home and stops asking for the session.
     *
     * @return array{revision: int, checksum: ?string, schema_version: int, engine_version: int, published_at: ?string}
     */
    public function revision(): array
    {
        $empty = [
            'revision' => 0,
            'checksum' => null,
            'schema_version' => ComponentCapabilityRegistry::SCHEMA_VERSION,
            'engine_version' => ComponentCapabilityRegistry::CURRENT_ENGINE_VERSION,
            'published_at' => null,
        ];

        if (!$this->tablesReady()) {
            return $empty;
        }

        try {
            return Cache::remember(StorefrontContext::current()->scopedCacheKey(self::CACHE_PREFIX . 'revision'), self::CACHE_TTL, function () use ($empty) {
                $version = $this->versionServedToTheApps();
                if ($version === null) {
                    return $empty;
                }

                // Every live campaign on every page: a campaign on a custom page must move this
                // checksum too, or apps holding that page never learn it changed.
                $checksum = $this->syncStamp($version);

                return [
                    'revision' => (int) ($version->revision ?: 1),
                    // A live campaign folds into the checksum: the app's "did anything change"
                    // question must answer YES when an overlay opened or closed, and the stored
                    // revision knows nothing about overlays.
                    'checksum' => $checksum,
                    'schema_version' => ComponentCapabilityRegistry::SCHEMA_VERSION,
                    'engine_version' => ComponentCapabilityRegistry::CURRENT_ENGINE_VERSION,
                    'published_at' => $version->published_at?->toIso8601String(),
                ];
            });
        } catch (\Throwable) {
            // A theme lookup that fails must read as "nothing published", never as an error the
            // client has to handle: the app's own fallback home is a better answer than a crash.
            return $empty;
        }
    }

    /**
     * The full page, shaped for this client.
     *
     * @return array{
     *     page: string, revision: int, schema_version: int, engine_version: int,
     *     checksum: string, published_at: ?string, tokens: array, sections: array,
     *     compatibility: array
     * }
     */
    public function payload(string $page, ViewerContext $viewer): array
    {
        if (!$this->tablesReady()) {
            return $this->emptyPayload($page);
        }

        try {
            // Experiment assignments are read ONCE and feed both the cache key and the build:
            // two separate reads could disagree across a status flip and cache one variant's
            // content under another's key for the whole TTL.
            $assignments = $this->assignments($page, $viewer);

            return Cache::remember(
                StorefrontContext::current()->scopedCacheKey(
                    self::CACHE_PREFIX . $page . '_' . $this->fingerprint($viewer)
                        . $this->profilesStamp() . $this->campaignKeyPart($page) . $this->experimentKeyPart($assignments),
                ),
                self::CACHE_TTL,
                fn () => app(WholesaleBuyer::class)->asNobody(work: fn (): array => $this->build($page, $viewer, null, $assignments)),
            );
        } catch (\Throwable) {
            return $this->emptyPayload($page);
        }
    }

    /**
     * One unpublished version, delivered as if it were live.
     *
     * Not cached, and deliberately not sharing a code path with anything that is: a draft changes
     * on every save, and a preview that could be served from a cache — or could poison one a real
     * shopper reads — is worse than no preview. `preview` travels in the payload so the client can
     * say so on screen; a build that ignores the key simply renders the draft, which is what was
     * asked for.
     *
     * @return array<string, mixed>
     */
    public function previewPayload(ThemeVersion $version, string $page, ViewerContext $viewer): array
    {
        try {
            return ['preview' => true] + $this->build($page, $viewer, $version);
        } catch (\Throwable) {
            return ['preview' => true] + $this->emptyPayload($page);
        }
    }

    /**
     * Drop every cached delivery — called on publish, alongside the storefront's own flush. For the storefronts given only (F-02), or for every storefront when none is given.
     *
     * @param list<string>|null $storefronts
     */
    public function flush(?array $storefronts = null): void
    {
        $keysOf = static fn (string $key): array => $storefronts === null ? StorefrontContext::keysForEveryStorefront($key) : StorefrontContext::keysForStorefronts(countries: $storefronts, key: $key);

        foreach ($keysOf(self::CACHE_PREFIX . 'revision') as $key) {
            Cache::forget($key);
        }

        // Per-client payloads are keyed by a capability fingerprint nobody enumerates, so they
        // cannot be forgotten one by one. They carry the revision in their key instead: a publish
        // moves the revision, which strands every old entry to expire on its own TTL.
        foreach ($keysOf(self::CACHE_PREFIX . 'home_index') as $key) {
            Cache::forget($key);
        }
    }

    /**
     * Stamp a version with the revision and checksum a client syncs against.
     *
     * Called at publish time inside the publishing transaction, so a version becomes live and
     * becomes addressable in the same commit — a client can never observe a published version that
     * has no revision.
     */
    public function stampVersion(ThemeVersion $version): ThemeVersion
    {
        // Code can reach a publish before the revision migration has run (a deploy is not atomic
        // with its migrations, and the theme tests build their schemas by hand). Publishing still
        // works then — the version simply is not addressable until the columns exist.
        if (!Schema::hasColumn($version->getTable(), 'revision')) {
            return $version;
        }

        $highest = (int) ThemeVersion::query()
            ->where('theme_id', $version->theme_id)
            // Locked: two concurrent publishes reading the same max would mint the same revision,
            // and the app's sync protocol depends on revisions never repeating.
            ->lockForUpdate()
            ->max('revision');

        $version->revision = $highest + 1;
        $version->checksum = $this->checksumFor($version);
        $version->save();

        return $version;
    }

    // ---------------------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function build(string $page, ViewerContext $viewer, ?ThemeVersion $version = null, ?array $assignments = null): array
    {
        $version ??= $this->versionServedToTheApps();
        if ($version === null) {
            return $this->emptyPayload($page);
        }

        $rows = ThemeSection::with('blocks')
            ->where('theme_version_id', $version->id)
            ->where('page', $page)
            ->orderBy('sort_order')
            ->get();

        if (ShopScreens::has(slug: $page)) {
            $rows = $rows->filter(static fn (ThemeSection $row): bool => $row->type === ShopScreens::THE_PAGE || ShopScreens::takes(slug: $page, type: $row->type));
        }

        $sections = [];
        $withheld = [];

        // A channel with no renderer behind it is the honest empty answer (ComponentCapabilityRegistry::servableToChannel): the page is never composed for it, and the types it
        // would have been sent are named in the report, the way a type an app cannot draw is.
        $channelDrawsNothing = $this->capabilities->servableToChannel($viewer->channel(), $viewer) === [];

        // Experiment assignments for this viewer (Phase 3.5): a settings patch per targeted
        // section uuid, resolved by payload() so the cache key and this content agree; the
        // preview path passes none and resolves here. Empty on any failure — control is the
        // answer to every problem (§48).
        $assignments ??= $this->assignments($page, $viewer);

        foreach ($rows as $row) {
            $section = [
                'is_visible' => (bool) $row->is_visible,
                'settings'   => $row->settings ?? [],
                'starts_at'  => $row->starts_at,
                'ends_at'    => $row->ends_at,
                'platforms'  => $row->platforms,
                'audience'   => $row->audience,
                // Without this key the channel rule was inert on this path: a section restricted
                // to the web was still delivered to every app.
                'channels'   => $row->channels ?? null,
            ];

            if (!$this->visibility->passes($section, $viewer)) {
                continue;
            }

            if ($channelDrawsNothing) {
                $withheld[$row->type] ??= self::NO_RENDERER_FOR_CHANNEL;
                continue;
            }

            // A type this client cannot draw is recorded and skipped. Recorded, because "the app
            // shows 9 of my 11 sections" needs an answer, and the response is the only place a
            // support conversation can get one.
            if ($viewer->platform !== ViewerContext::PLATFORM_WEB
                && !$this->capabilities->clientHolds($row->type, $viewer)) {
                $withheld[$row->type] ??= $this->capabilities->exclusionReason($row->type)
                    ?? 'this_build_does_not_report_support_for_this_section';
                continue;
            }

            $sections[] = $this->present($row, $viewer, $assignments);
        }
        $sections = array_values(array_filter($sections));

        // Campaign overlay (§33): live overrides join the delivered list through the same
        // present() pipeline as stored sections — same normalisation, same action typing, same
        // capability withholding. Any failure serves the base payload unchanged (§37).
        try {
            $campaigns = app(\App\Services\Commerce\CampaignResolver::class);
            $overrides = $channelDrawsNothing ? [] : $campaigns->overridesFor($page);

            if ($overrides !== []) {
                $sections = $campaigns->splice(
                    $sections,
                    $overrides,
                    function (array $definition, int $campaignId) use ($viewer, &$withheld) {
                        // A type this SERVER does not render is a corrupted row, whatever wrote
                        // it; and a type this CLIENT cannot draw is withheld exactly as a stored
                        // section of that type would be — named in the compatibility report, so
                        // "the campaign shows on the web and not on my phone" has an answer.
                        if (!isset($this->registry->types()[$definition['type'] ?? ''])) {
                            return null;
                        }
                        if ($viewer->platform !== ViewerContext::PLATFORM_WEB
                            && !$this->capabilities->clientHolds($definition['type'], $viewer)) {
                            $withheld[$definition['type']] ??= $this->capabilities->exclusionReason($definition['type'])
                                ?? 'this_build_does_not_report_support_for_this_section';
                            return null;
                        }

                        $row = new ThemeSection();
                        $row->forceFill([
                            'uuid'     => 'campaign-' . $campaignId . '-' . $definition['type'],
                            'type'     => $definition['type'],
                            'settings' => $definition['settings'] ?? [],
                            'is_visible' => true,
                        ]);
                        $row->setRelation('blocks', collect(array_map(function (array $block) {
                            $model = new \App\Models\ThemeBlock();
                            $model->forceFill([
                                'type' => $block['type'], 'settings' => $block['settings'] ?? [],
                                'is_visible' => true, 'sort_order' => 1,
                            ]);

                            return $model;
                        }, $definition['blocks'] ?? [])));

                        return $this->present($row, $viewer);
                    },
                    fn (array $section) => $section['type'] ?? null,
                );
            }
        } catch (\Throwable) {
            // The base payload is the answer whenever the overlay cannot be.
        }

        $payload = [
            'page'           => $page,
            'revision'       => (int) ($version->revision ?: 1),
            // The SAME value /theme/version serves as its checksum. The per-client checksum below
            // is an ETag over delivered bytes and can never equal the version endpoint's stored
            // hash — comparing the two made every resume look like a change. This is the sync
            // validator; the checksum stays the cache validator.
            'content_stamp'  => $this->syncStamp($version),
            'schema_version' => ComponentCapabilityRegistry::SCHEMA_VERSION,
            'engine_version' => ComponentCapabilityRegistry::CURRENT_ENGINE_VERSION,
            'published_at'   => $version->published_at?->toIso8601String(),
            'tokens'         => $this->tokens($version),
            'sections'       => $sections,
            'compatibility'  => [
                'delivered' => count($sections),
                'withheld'  => $withheld,
            ],
        ];

        if ($this->capabilities->drawsAroundItsOwnScreens($viewer)) {
            $payload['title'] = $this->titleOf(page: $page, version: $version);
            $payload['screens'] = $this->screensWithSections($version);
            $payload['screens_by_subject'] = $this->screensByTheirSubject($version);
        }

        // The ETag is computed over what is actually being delivered, not over the stored version:
        // two clients with different capabilities hold genuinely different pages and must not
        // share a validator, or the weaker one would be told it is up to date with the other's.
        $payload['checksum'] = substr(hash('sha256', json_encode($payload)), 0, 32);

        return $payload;
    }

    /** @return list<string> the screens of the shop something was arranged around, so that an app asks for those and for no other */
    private function screensWithSections(ThemeVersion $version): array
    {
        return ThemeSection::query()
            ->where('theme_version_id', $version->id)
            ->whereIn('page', ShopScreens::slugs())
            ->where('type', '!=', ShopScreens::THE_PAGE)
            ->where('is_visible', true)
            ->distinct()->orderBy('page')->pluck('page')->all();
    }

    /** @return list<string> those of them where the brand, the department or the product of the page decides what is sent, so that an app says which it shows */
    private function screensByTheirSubject(ThemeVersion $version): array
    {
        return ThemeSection::query()
            ->where('theme_version_id', $version->id)
            ->whereIn('page', PageSubject::OF_EITHER)
            ->where('is_visible', true)
            ->orderBy('page')->get(['page', 'settings'])
            ->filter(static fn (ThemeSection $row): bool => PageSubject::isAskedBy(settings: $row->settings ?? []))
            ->pluck('page')->unique()->values()->all();
    }

    /**
     * One section as a client renders it, or null where it shows the brand or the department of a page that has none.
     *
     * @return array<string, mixed>|null
     */
    private function present(ThemeSection $row, ViewerContext $viewer, array $assignments = []): ?array
    {
        // The experiment patch lands FIRST, then the language folds (Phase 3.5): a variant can
        // carry its own per-locale text and have it localise like anything else, and no override
        // key can ride a patch into a payload — after the collapse, `title` IS the title for the
        // `lang` header this client sent, whatever wrote it.
        [$settings, $experiment] = app(\App\Services\Commerce\ExperimentResolver::class)
            ->patch($row->uuid, $this->registry->normalizeSettings($row->type, $row->settings ?? []), $assignments);

        $settings = LocalisedSettings::collapse($settings, $viewer->locale, $this->registry->localeOverrideKeys($row->type));
        $settings = $this->versioned($settings, $this->registry->schemaFor($row->type), $viewer);
        $settings = array_diff_key($settings, array_flip($this->registry->internalKeys($row->type)));
        $settings = $viewer->subject === null ? $settings : $viewer->subject->fill(type: $row->type, settings: $settings);
        if ($settings === null) {
            return null;
        }

        $type = $row->type;
        $blocks = ContainerAreas::visibleBlocks(section: $row)
            ->map(fn ($block) => ['id' => $block->id, 'type' => $block->type, 'settings' => $this->blockAsRead($block, $viewer)])
            ->values()->all();
        if ($type === ContainerAreas::SECTION && $viewer->platform !== ViewerContext::PLATFORM_WEB && !in_array($type, $viewer->supportedComponents, true)) {
            $type = ComponentLibrary::inTheApp($type);
            $blocks = ContainerAreas::asColumns($blocks);
            $settings = [...$this->registry->normalizeSettings($type, []), ...$settings, 'columns' => max(1, count($blocks)), 'columns_mobile' => $settings['on_a_phone'] === 'two' ? 2 : 1];
        }
        $blocks = array_map(fn (array $block): array => [...$block, 'settings' => $this->shape($block['settings'], $viewer)], $blocks);

        // One section whose shop data cannot be read goes without it; it never takes the page with it.
        $blocks = rescue(fn (): array => $this->blocksReadFromTheShop($row->type, $settings, $blocks), $blocks);
        $fromTheShop = rescue(fn (): array => $this->readFromTheShop($row->type, $settings, $blocks), []);

        if ($row->type === 'stats_bar') {
            $stats = $this->resolver->storeStats();
            foreach ($blocks as &$block) {
                $source = $block['settings']['source'] ?? null;
                if ($source && isset($stats[$source])) {
                    $block['settings']['value'] = (string) $stats[$source];
                }
            }
            unset($block);
        }

        $bannerBacked = array_intersect(
            array_column($blocks, 'type'),
            SectionRegistry::BANNER_BACKED_BLOCK_TYPES,
        ) !== [];

        // store_banner has no child blocks: on the web its banners are resolved LIVE from
        // Promotion -> Banners at render time. Without this, the app received the section with no
        // cards at all and hid it — which is how the merchant's MAIN BANNER could be on the web
        // and absent from every phone. Resolved through the same resolver the web uses, so the
        // two can never disagree about which banners show or in what order.
        $storeCards = null;
        if ($row->type === 'store_banner') {
            $storeCards = array_map(
                fn (array $card) => $this->withActions($this->absolutize($card)),
                $this->resolver->dashboardBanners(
                    (string) ($settings['banner_type'] ?? 'Main Banner'),
                    max(1, (int) ($settings['limit'] ?? 6)),
                ),
            );
        }

        // banner_strip carries no child blocks — its one banner lives in the section settings.
        // The app's banner renderer draws CARDS, so the settings become the card here; without
        // this the section arrived with cards: null and the app hid it while the web showed it.
        $stripCards = null;
        if ($row->type === 'banner_strip' && trim((string) ($settings['image'] ?? '')) !== '') {
            $stripCards = [$this->actions->annotate($this->absolutize(array_filter([
                'type'        => 'banner',
                'image'       => $settings['image'],
                'eyebrow'     => $settings['eyebrow'] ?? null,
                'title'       => $settings['title'] ?? null,
                'subtitle'    => $settings['subtitle'] ?? null,
                'link'        => $settings['link'] ?? null,
                'button_text' => $settings['button_text'] ?? null,
                // The merchant's strip text color travels with the card — the app reads a
                // card's text_color, and without it every strip fell back to white.
                'text_color'  => $settings['text_color'] ?? null,
                'image_mobile' => $settings['image_mobile'] ?? null,
                'image_dark'   => $settings['image_dark'] ?? null,
                'image_fit'    => $settings['image_fit'] ?? null,
                'focal_point'  => $settings['focal_point'] ?? null,
            ], static fn ($value) => $value !== null && $value !== '')))];
        }

        return [
            // The uuid is the identity a client keeps across publishes; the id is what the
            // builder's preview maps a click back to. Both travel, because they answer different
            // questions and a client that guesses wrong gets subtly broken state.
            'uuid'     => $row->uuid,
            'id'       => $row->id,
            'type'     => $type,
            // The layout the merchant chose, lifted out of the settings bag it is stored in.
            // Clients branch on it, and reading it from one key means they no longer have to know
            // that most types call it `style` and one calls it `layout`.
            'variant'  => $this->variantOf($type, $settings),
            // The contract generation this section is delivered under. A client that negotiated a
            // lower version for this type never receives it — but one that simply ignores the key
            // behaves exactly as it does today, which is what every installed build does.
            'component_version' => $this->registry->types()[$type]['version'] ?? 1,
            'settings' => [...$this->shape($settings, $viewer), ...$fromTheShop],
            'blocks'   => $blocks,
            'cards'    => $storeCards ?? $stripCards ?? ($bannerBacked
                ? array_map(
                    fn (array $card) => $this->withActions($this->absolutize($card)),
                    $this->resolver->blockCards($row->blocks->where('is_visible', true)->map(fn ($b) => [
                        'type' => $b->type,
                        'settings' => $this->blockAsRead($b, $viewer),
                    ])->values()->all()),
                )
                : null),
            'source'   => $this->sources->for($type, $settings, $blocks, shelvesOfTheWebsite: $this->capabilities->drawsAroundItsOwnScreens($viewer)),
            // Which experiment variant this section is, when it is one. Optional and additive:
            // clients that ignore it render the variant they were given, which is the point.
            'experiment' => $experiment,
            // Where the heading's "view all" leads, decided from what the section shows rather
            // than from its type alone — so a rail scoped to one category opens that category on
            // the phone, exactly as it does on the web. `none` when the section leads nowhere.
            'view_all' => $this->destinations->actionFor($type, $settings),
        ];
    }

    /**
     * The cards of a section whose content is written elsewhere: approved reviews as cards, and a question under the names every installed app reads.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<int, array{id: int, type: string, settings: array<string, mixed>}>  $blocks
     * @return array<int, array{id: int, type: string, settings: array<string, mixed>}>
     */
    private function blocksReadFromTheShop(string $type, array $settings, array $blocks): array
    {
        return match ($type) {
            'faq' => array_map(static fn (array $block): array => [...$block, 'settings' => [
                ...$block['settings'],
                'title' => $block['settings']['question'] ?? '',
                'body'  => $block['settings']['answer'] ?? '',
            ]], $blocks),
            'offer_calendar' => array_map(static fn (array $block): array => [...$block, 'settings' => $block['settings'] + OfferCalendar::asSent(offer: $block['settings'])], $blocks),
            'testimonials' => $this->resolver->testimonials(limit: (int) ($settings['limit'] ?? 3), minRating: (int) ($settings['min_rating'] ?? 4))
                ->map(static fn (Review $review): array => ['id' => $review->id, 'type' => 'review', 'settings' => [
                    'title'    => trim("{$review->customer?->f_name} {$review->customer?->l_name}") ?: translate('a_customer'),
                    'body'     => Str::limit($review->comment, 150),
                    'subtitle' => $review->product?->name ?? translate('verified_customer'),
                    'rating'   => max(1, min(5, (int) $review->rating)),
                ]])->all(),
            default => $blocks,
        };
    }

    /**
     * What the website's own drawing of a section reads from the shop and an app has no other way to ask for.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<int, array{id: int, type: string, settings: array<string, mixed>}>  $blocks
     * @return array<string, mixed>
     */
    private function readFromTheShop(string $type, array $settings, array $blocks): array
    {
        return match ($type) {
            'social_links' => ['accounts' => $this->resolver->socialAccounts()
                ->map(static fn (SocialMedia $account): array => ['name' => $account->name, 'link' => $account->link])->all()],
            'brand_story', 'brand_showcase' => $this->brandOf((int) ($settings['brand_id'] ?? 0)),
            'category_showcase' => $this->showcaseOf($settings),
            'vendor_showcase' => $this->shopOf($settings),
            'identity_rail' => app(ProfilesInTheApp::class)->rail($settings),
            'identity_feature' => app(ProfilesInTheApp::class)->feature($settings),
            'blog_posts' => ['posts' => $this->resolver->blogPosts(limit: (int) ($settings['limit'] ?? 3))->map($this->postAsRead(...))->values()->all()],
            'trending_searches' => ['terms' => $this->resolver->searchTerms(settings: $settings, blocks: $blocks)
                ->map(fn (object $term): array => array_filter(['term' => $term->term, 'searches' => $term->searches, 'action' => $term->link === null ? null : $this->actions->resolve($term->link)],
                    static fn (mixed $said): bool => $said !== null))->all()],
            'coupon_strip' => ['coupons' => $this->resolver->coupons(limit: (int) ($settings['limit'] ?? 4))
                ->map(static fn (Coupon $coupon): array => $coupon->only(['id', 'title', 'code', 'coupon_type', 'discount_type', 'discount', 'min_purchase', 'max_discount'])
                    + ['expire_date' => Carbon::parse($coupon->expire_date)->toDateString()])->values()->all()],
            default => [],
        };
    }

    /** The name of a page as the website writes it, or null for the home page, which has the logo there. */
    private function titleOf(string $page, ThemeVersion $version): ?string
    {
        if (ShopScreens::has(slug: $page)) {
            return translate(ShopScreens::titleOf(slug: $page));
        }

        return ExperiencePage::query()->where(['theme_id' => $version->theme_id, 'slug' => $page, 'kind' => ExperiencePage::KIND_CUSTOM])->first()?->displayTitle();
    }

    /** @return array{}|array{shop: array<string, mixed>} */
    private function shopOf(array $settings): array
    {
        $shown = $this->resolver->vendorShowcase($settings);

        return $shown === null ? [] : ['shop' => app(VendorSummaryService::class)->summarizeShop($shown['shop'])];
    }

    /** @return array{title: string, image: string, published_at: string, action: array<string, mixed>} */
    private function postAsRead(Blog $post): array
    {
        return [
            'title' => (string) $post->title,
            'image' => getStorageImages(path: $post->thumbnail_full_url, type: 'blog'),
            'published_at' => Carbon::parse($post->publish_date)->toIso8601String(),
            'action' => $this->actions->resolve(Route::has('frontend.blog.details') && $post->slug ? route('frontend.blog.details', ['slug' => $post->slug]) : null),
        ];
    }

    /** @return array{}|array{brand: array{id: int, name: string, slug: string, image: string}} */
    private function brandOf(int $brandId): array
    {
        $brand = $this->resolver->brand($brandId);

        return $brand === null ? [] : ['brand' => [
            'id' => $brand->id, 'name' => $brand->name, 'slug' => $brand->slug,
            'image' => getStorageImages(path: $brand->image_full_url, type: 'brand'),
        ]];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{}|array{showcase: array{banner: array<string, mixed>|null, sub_categories: array<int, array{id: int, name: string, slug: string}>}}
     */
    private function showcaseOf(array $settings): array
    {
        $entrance = $this->resolver->categoryEntrance($settings);

        return $entrance === null ? [] : ['showcase' => [
            'banner' => $entrance['banner'],
            'sub_categories' => $entrance['sub_categories']
                ->map(static fn (Category $category): array => ['id' => $category->id, 'name' => $category->name, 'slug' => $category->slug])->values()->all(),
        ]];
    }

    /** A card's settings in this client's language, for its market and, for an app, with the values kept for the app. */
    private function blockAsRead(ThemeBlock $block, ViewerContext $viewer): array
    {
        return $this->versioned(
            LocalisedSettings::collapse(
                $this->registry->normalizeBlockSettings($block->type, $block->settings ?? []),
                $viewer->locale,
                $this->registry->blockLocaleOverrideKeys($block->type),
            ),
            $this->registry->blockSchemaFor($block->type),
            $viewer,
        );
    }

    private function versioned(array $settings, array $schema, ViewerContext $viewer): array
    {
        return SettingVersions::fold(
            settings: $settings,
            schema: $schema,
            market: static fn (): ?string => StorefrontContext::current()->storefront,
            app: $viewer->platform === ViewerContext::PLATFORM_APP,
        );
    }

    /**
     * The display variant a section is stored with, whichever key its type uses.
     *
     * Null for a type with one look — the client then has nothing to branch on, which is correct.
     */
    private function variantOf(string $type, array $settings): ?string
    {
        $key = $this->registry->variantKeyFor($type);

        if ($key === null) {
            return null;
        }

        $variant = $settings[$key] ?? null;

        return is_string($variant) && $variant !== '' ? $variant : null;
    }

    /**
     * Settings resolved for this client: the right breakpoint, whole image URLs, typed actions.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function shape(array $settings, ViewerContext $viewer): array
    {
        return $this->withActions($this->absolutize($this->forBreakpoint($settings, $viewer->device)));
    }

    /**
     * @param  array<string, mixed>  $written  settings or a card, with the link of its button and of its second one
     * @return array<string, mixed>
     */
    private function withActions(array $written): array
    {
        return $this->actions->annotate($this->actions->annotate($written), linkKey: 'second_link', actionKey: 'second_action');
    }

    /**
     * Per-breakpoint overrides collapsed onto their base keys.
     *
     * The builder stores `columns`, `columns_tablet`, `columns_mobile`; the web picks at render
     * time because one page serves every width. A native client has exactly one width, so the
     * winning value is resolved here and the siblings are left in place for a client that wants
     * to re-resolve on rotation.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function forBreakpoint(array $settings, string $device): array
    {
        if ($device === ViewerContext::DEVICE_DESKTOP) {
            return $settings;
        }

        $suffix = '_' . $device;

        foreach ($settings as $key => $value) {
            if (str_ends_with($key, $suffix) && $value !== null && $value !== '') {
                $settings[substr($key, 0, -strlen($suffix))] = $value;
            }
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function absolutize(array $values): array
    {
        foreach (array_merge(self::IMAGE_KEYS, array_map(static fn (string $key): string => "{$key}_dark", self::IMAGE_KEYS)) as $key) {
            $value = $values[$key] ?? null;

            if (is_string($value) && str_starts_with($value, '/')) {
                $values[$key] = url($value);
            }
        }

        // A frames list is a list of images: the sections endpoint absolutizes it, and the two
        // surfaces must hand the phone the same URLs.
        if (isset($values['images']) && is_array($values['images'])) {
            $values['images'] = array_map(
                static fn ($image) => is_string($image) && str_starts_with($image, '/') ? url($image) : $image,
                $values['images'],
            );
        }

        return $values;
    }

    /**
     * The design tokens both renderers consume — the same resolved settings the storefront's
     * <head> writes as CSS custom properties, handed to the app as data.
     *
     * @return array<string, mixed>
     */
    private function tokens(ThemeVersion $version): array
    {
        $settings = $this->manager->resolveSettings($version, ThemeVersion::CHANNEL_APP);

        return [
            'colors'     => $settings['colors'] ?? [],
            'typography' => $settings['typography'] ?? [],
            'layout'     => $settings['layout'] ?? [],
            // A logo is a path and its size is a number: the size a merchant sets must reach the app, which draws the logo at that size.
            'branding'   => $this->absolutize(array_map(
                fn ($value) => (is_string($value) && $value !== '') || is_int($value) || is_float($value) ? $value : null,
                $settings['branding'] ?? [],
            )),
        ] + (isset($settings['experience']) ? ['experience' => ExperienceContract::forTheApp($settings['experience'])] : []);
    }

    /**
     * A stable identity for everything that changes what this client is served.
     *
     * The revision is in the key so a publish strands every stale entry at once without having to
     * enumerate capability sets that nobody records. The capability list is sorted before hashing,
     * because two clients that report the same components in a different order hold the same page.
     */
    /**
     * This viewer's experiment assignments, or none — control answers every failure (§48).
     *
     * @return array<string, array<string, mixed>>
     */
    private function assignments(string $page, ViewerContext $viewer): array
    {
        try {
            return app(\App\Services\Commerce\ExperimentResolver::class)
                ->assignmentsFor($page, $viewer->experimentSubject);
        } catch (\Throwable) {
            return [];
        }
    }

    /** The cache-key fragment the already-resolved assignments contribute. */
    private function experimentKeyPart(array $assignments): string
    {
        if ($assignments === []) {
            return '';
        }

        ksort($assignments);

        return '_x' . substr(hash('crc32b', json_encode(array_map(
            fn (array $assignment) => $assignment['variant'],
            $assignments,
        ))), 0, 8);
    }

    /** The cache-key fragment the live campaign set contributes; empty when none is live. */
    /** What moves when the people a page shows do. Null while the app shows none, which keeps every stamp and key it had. */
    private function profilesStamp(): ?string
    {
        $stamp = rescue(static fn (): string => app(ProfilesInTheApp::class)->stamp(), '', false);

        return $stamp === '' ? null : 'p' . $stamp;
    }

    private function campaignKeyPart(string $page): string
    {
        $stamp = $this->campaignStamp($page);

        return $stamp === null ? '' : '_c' . $stamp;
    }

    /**
     * The one sync validator both endpoints speak: the stored structural checksum, with every
     * live campaign folded in. /theme/version serves it as `checksum`; /theme/home echoes it as
     * `content_stamp` — the pair being equal is what lets the app's cheap "did anything change"
     * check actually answer NO.
     */
    private function syncStamp(ThemeVersion $version): ?string
    {
        $stamp = $this->campaignStamp(null);

        if ($version->checksum === null) {
            return $stamp;
        }

        return implode('-', array_filter([$version->checksum, $this->sharedIdentityStamp($version), $this->profilesStamp(), $stamp], static fn (?string $part): bool => $part !== null));
    }

    /**
     * The stamp of the shared identity a theme of another storefront inherits (F-12), so that what the app asks and what it is delivered move when the identity does, though the version of the theme does
     * not. Null for a theme that inherits nothing, which keeps every stamp it had.
     */
    private function sharedIdentityStamp(ThemeVersion $version): ?string
    {
        $shared = app(StorefrontThemeResolver::class)->sharedIdentityBeneath(version: $version, channel: ThemeVersion::CHANNEL_APP);

        return $shared === [] ? null : 'i' . substr(hash('crc32b', json_encode($shared)), 0, 8);
    }

    private function campaignStamp(?string $page = 'home'): ?string
    {
        try {
            return app(\App\Services\Commerce\CampaignResolver::class)->stamp($page);
        } catch (\Throwable) {
            return null;
        }
    }

    private function fingerprint(ViewerContext $viewer): string
    {
        $components = $viewer->supportedComponents;
        sort($components);

        return substr(hash('sha256', implode('|', [
            // Checksum, not the bare number: revision 5 of theme A and revision 5 of theme B are
            // different pages, and an activation must never serve the old theme from cache.
            (string) $this->revision()['checksum'] . '#' . $this->revision()['revision'],
            $viewer->platform,
            $viewer->device,
            $viewer->audience(),
            // The channel decides which sections a client is sent (SectionVisibility), and the response already says it varies by X-UI-Channel: without it in the key the client that
            // asks first decides what the others get, and a section kept for the seller app is sent to the customer app. Two apps are both `platform: app`, so the platform alone
            // does not separate them. ONCE: two lanes fixed this same defect independently (F-03 criterion 2 and F-09.1) and a merge kept both lines, which put the channel in the
            // key twice -- harmless to the hash, but it moved every key away from the one both lanes' own tests restate, so the cache both of them describe was not the cache the
            // delivery used.
            $viewer->channel(),
            // The matched segment SET joins the key (§64–65): what varies the response must vary
            // the cache. Bounded by the segments actually defined, not by customers — two repeat
            // buyers share one entry, and no customer data is ever IN a shared value.
            implode(',', $viewer->segments),
            // Text is folded to the request's language before caching, so the language is part of
            // what makes two deliveries the same delivery. Without it, the first shopper's locale
            // would warm the cache for everybody's.
            (string) $viewer->locale,
            $viewer->uiEngineVersion,
            $viewer->uiSchemaVersion,
            implode(',', $components),
            (string) $viewer->subject?->key(),
        ])), 0, 24);
    }

    /**
     * The checksum stored on a version: a hash of its structure, so republishing identical content
     * does not cost every installed app a download.
     */
    private function checksumFor(ThemeVersion $version): string
    {
        $structure = ThemeSection::with('blocks')
            ->where('theme_version_id', $version->id)
            ->orderBy('page')->orderBy('sort_order')
            ->get()
            ->map(fn (ThemeSection $section) => [
                $section->uuid, $section->page, $section->type, $section->sort_order,
                $section->is_visible, $section->settings,
                $section->starts_at?->toIso8601String(), $section->ends_at?->toIso8601String(),
                $section->platforms, $section->audience,
                ...$this->channelRestrictionOf($section),
                $section->blocks->map(fn ($block) => [
                    $block->type, $block->sort_order, $block->is_visible, $block->settings,
                ])->all(),
            ])->all();

        return substr(hash('sha256', json_encode([$version->settings, $structure])), 0, 32);
    }

    /**
     * The channel restriction of a section as it joins the checksum: nothing for a section that is not restricted, so republishing content that never had one gives the checksum it always gave,
     * and the channels in one order otherwise, so naming the same channels in another order is not a change. A change of the channels alone moves the checksum (F-03).
     *
     * @return list<array{channels: list<string>}>
     */
    private function channelRestrictionOf(ThemeSection $section): array
    {
        $channels = Channel::tokens($section->channels);
        sort($channels);

        return $channels === [] ? [] : [['channels' => $channels]];
    }

    /** @return array<string, mixed> */
    private function emptyPayload(string $page): array
    {
        return [
            'page'           => $page,
            'revision'       => 0,
            'schema_version' => ComponentCapabilityRegistry::SCHEMA_VERSION,
            'engine_version' => ComponentCapabilityRegistry::CURRENT_ENGINE_VERSION,
            'checksum'       => null,
            'published_at'   => null,
            'tokens'         => [],
            'sections'       => [],
            'compatibility'  => ['delivered' => 0, 'withheld' => []],
        ];
    }

    /** F-02: the version the APPS are served, which stays what it was while a redesign goes live on the website alone. */
    private function versionServedToTheApps(): ?ThemeVersion
    {
        return app(StorefrontThemeResolver::class)->versionServedToTheApps();
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('themes')
            && Schema::hasTable('theme_versions')
            && Schema::hasTable('theme_sections');
    }
}