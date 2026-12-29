<?php

namespace App\Services\Theme;

use App\Models\Product;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Checkout\BundleOffers;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\Theme\Components\ContainerAreas;
use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Studio\DemoPictures;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * What is wrong with a version, asked before it becomes what every customer sees.
 *
 * Publishing is the one irreversible-feeling action in the builder: a draft is private and a
 * published version is the shop. Everything needed to catch a broken publish already existed — the
 * readiness rule knows a section will not render, the compatibility report knows the app will not
 * receive it — but nothing asked them at the moment it mattered, so a merchant found out by
 * looking at the live site, or did not find out at all.
 *
 * Two severities, and the line between them is who can fix it:
 *
 *   blocking — the merchant left something unset. The section will silently not appear, and one
 *              click in the panel they are already in resolves it. Publishing waits.
 *   warning  — the configuration is right and the world is not: no coupon is live, the app has no
 *              renderer for this type, the schedule has passed. Publishing proceeds; the merchant
 *              is told what they are shipping.
 *
 * Nothing here re-derives an answer that already has an owner. {@see SectionReadiness} decides
 * whether a section renders and {@see ThemeCompatibilityReport} decides what the app receives;
 * this decides what to do about it.
 */
class PublishValidator
{
    public const BLOCKING = 'blocking';
    public const WARNING  = 'warning';

    public const SHOWS_DEMO_PICTURES = 'demonstration_pictures_are_still_shown_here';

    /** How long a verdict may lag the shop it describes. */
    private const CACHE_TTL = 300;

    private const CACHE_PREFIX = 'theme_publish_check_';

    public function __construct(
        private readonly SectionReadiness $readiness,
        private readonly SectionRegistry $registry,
        private readonly ComponentCapabilityRegistry $capabilities,
        private readonly ThemeManager $themes,
        private readonly ExperienceContrast $contrast,
        private readonly DemoPictures $demoPictures,
    ) {
    }

    /**
     * Every finding against a version.
     *
     * Cached, because answering costs a query per section and the two screens that ask are an admin
     * index listing every theme and a builder that reloads on every save. Editing a section drops
     * the entry outright ({@see forget()}, called from the section and block models), so a merchant
     * never reads a stale verdict about a fix they just made. Only the shop's own state — a coupon
     * expiring, a product selling out — may lag, and that only ever moves a warning.
     *
     * @return array{blocking: array<int, array<string, mixed>>, warnings: array<int, array<string, mixed>>}
     */
    public function inspect(ThemeVersion $version): array
    {
        return Cache::remember(
            self::CACHE_PREFIX . $version->id,
            self::CACHE_TTL,
            fn () => $this->run($version),
        );
    }

    /** Drop a version's cached verdict — its sections have changed. */
    public static function forget(int|string|null $versionId): void
    {
        if ($versionId !== null) {
            Cache::forget(self::CACHE_PREFIX . $versionId);
        }
    }

    /**
     * @return array{blocking: array<int, array<string, mixed>>, warnings: array<int, array<string, mixed>>}
     */
    private function run(ThemeVersion $version): array
    {
        $sections = ThemeSection::query()
            ->with('blocks')
            ->where('theme_version_id', $version->id)
            ->orderBy('page')
            ->orderBy('sort_order')
            ->get();

        $findings = [];

        foreach ($sections->where('is_visible', true) as $section) {
            foreach ($this->inspectSection($section) as $finding) {
                $findings[] = $finding;
            }
        }

        // A hidden section is not a problem: hiding one IS the merchant's fix for a section they
        // are not ready to publish, and flagging it would make the fix look like a new fault.

        $findings = [...$findings, ...$this->inspectPages($sections), ...$this->inspectPictures($version, $sections->where('is_visible', true)), ...$this->inspectLook($version)];

        return [
            'blocking' => array_values(array_filter($findings, static fn (array $f) => $f['severity'] === self::BLOCKING)),
            'warnings' => array_values(array_filter($findings, static fn (array $f) => $f['severity'] === self::WARNING)),
        ];
    }

    /** Whether this version may go live as it stands. */
    public function passes(ThemeVersion $version): bool
    {
        return $this->inspect($version)['blocking'] === [];
    }

    // ---------------------------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function inspectSection(ThemeSection $section): array
    {
        $types = $this->registry->types();

        // A type this server does not have is not a misconfiguration the merchant made: it is a
        // version authored against a different build (an import, or a downgrade). It renders
        // nothing anywhere, so it is the one thing worth stopping a publish over unconditionally.
        if (!isset($types[$section->type])) {
            return [$this->finding($section, self::BLOCKING,
                'this_section_type_does_not_exist_on_this_server_so_it_will_not_appear_anywhere',
                'remove_it_or_hide_it_before_publishing')];
        }

        $findings = [];
        $verdict = $this->readiness->verdict(
            $section->type,
            $section->settings ?? [],
            ContainerAreas::visibleBlocks(section: $section)->map(fn ($block) => [
                'type' => $block->type,
                'settings' => $block->settings ?? [],
            ])->values()->all(),
        );

        if ($verdict['state'] === SectionReadiness::NEEDS_CHOICE) {
            $findings[] = $this->finding($section, self::BLOCKING, $verdict['reason_key'],
                'open_this_section_and_make_the_choice_or_hide_it');
        } elseif ($verdict['state'] !== SectionReadiness::READY) {
            $findings[] = $this->finding($section, self::WARNING, $verdict['reason_key'],
                'it_will_appear_on_its_own_once_there_is_something_to_show');
        }

        // A section sourced from a collection that no longer exists (or was switched off) would
        // fall into the generic "nothing to show" warning above — true, but useless: the fix is
        // not "add products", it is "this reference is broken". Say so by name.
        $source = ContentSource::fromSettings($section->settings ?? []);
        if ($source->kind === 'collection' && $source->id !== null) {
            $resolver = app(\App\Services\Commerce\CollectionResolver::class);
            if ($resolver->ready() && $resolver->enabled() && $resolver->find($source->id) === null) {
                $findings[] = $this->finding($section, self::WARNING,
                    'the_collection_this_section_is_sourced_from_was_deleted_or_disabled',
                    'pick_another_collection_or_another_source');
            }
        }

        if (!$this->capabilities->isAppSafe($section->type)) {
            $findings[] = $this->finding($section, self::WARNING,
                $this->capabilities->exclusionReason($section->type) ?? 'no_app_renderer_exists_for_this_section',
                'it_will_show_on_the_website_and_not_in_the_mobile_app');
        }

        if ($section->type === 'bundle' && $this->discountsAProductOfASeller($section->settings ?? [])) {
            $findings[] = $this->finding($section, self::WARNING,
                'the_products_of_sellers_in_this_set_keep_their_own_price',
                'the_discount_of_a_set_is_taken_off_the_shops_own_products_only');
        }

        if ($section->type === 'bundle' && $this->asksShopsToPay($section->settings ?? [])) {
            $findings[] = $this->finding($section, self::WARNING,
                'the_platform_pays_until_each_shop_agrees_in_its_own_panel',
                'see_the_answers_of_the_shops_under_offers_and_deals');
        }

        if ($section->ends_at !== null && Carbon::now()->greaterThan($section->ends_at)) {
            $findings[] = $this->finding($section, self::WARNING,
                'this_sections_schedule_has_already_ended_so_it_will_not_appear',
                'clear_its_end_date_or_hide_it');
        }

        if ($this->reachesNoChannel($section)) {
            $findings[] = $this->finding($section, self::WARNING,
                'this_section_is_limited_to_a_channel_that_does_not_render_themes_yet',
                'add_the_website_or_the_customer_app_to_its_channels');
        }

        return $findings;
    }

    /**
     * Findings about a page as a whole rather than about one section on it.
     *
     * @param  \Illuminate\Support\Collection<int, ThemeSection>  $sections
     * @return array<int, array<string, mixed>>
     */
    private function inspectPages($sections): array
    {
        $visibleHome = $sections->where('is_visible', true)->where('page', 'home');

        if ($sections->where('page', 'home')->isNotEmpty() && $visibleHome->isEmpty()) {
            // Not blocking: the storefront falls back to its built-in home, which is a working
            // page. But a merchant who hid their last section did not mean to publish that.
            return [[
                'severity'   => self::WARNING,
                'section_id' => null,
                'uuid'       => null,
                'type'       => null,
                'label'      => 'home',
                'page'       => 'home',
                'reason_key' => 'every_section_on_the_home_page_is_hidden_so_the_built_in_home_page_will_be_shown',
                'fix_key'    => 'show_at_least_one_section_to_publish_your_own_home_page',
            ]];
        }

        return [];
    }

    /**
     * The sections that still show pictures that came with the theme: honest to look at while a shop is being set up, and not what it should open with.
     *
     * @param  \Illuminate\Support\Collection<int, ThemeSection>  $sections
     * @return array<int, array<string, mixed>>
     */
    private function inspectPictures(ThemeVersion $version, $sections): array
    {
        $shown = $this->demoPictures->shownIn($sections);
        $touched = $sections->whereIn('id', array_keys($shown));
        $pages = app(ExperiencePageService::class);
        $titles = $touched->pluck('page')->unique()->mapWithKeys(static fn (string $page): array => [$page => $pages->find(themeId: $version->theme_id, slug: $page)?->displayTitle()]);

        return $touched->map(fn (ThemeSection $section): array => $this->finding(
            $section, self::WARNING, self::SHOWS_DEMO_PICTURES, 'replace_them_with_pictures_of_your_own_before_you_open',
        ) + ['pictures' => $shown[$section->id], 'page_title' => $titles[$section->page]])->values()->all();
    }

    /**
     * Findings about the look of the version: words nobody could read stop it, and what only some customers will see is said.
     *
     * Asked of both surfaces, because a version may keep colours of its own for the app. A version that says nothing about its look only
     * inherits one, and that one was judged when its own theme published it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function inspectLook(ThemeVersion $version): array
    {
        if (empty($version->settings['experience'])) {
            return [];
        }

        $findings = [];

        foreach (ThemeVersion::CHANNELS as $channel) {
            $look = $this->themes->resolveSettings(version: $version, channel: $channel)['experience'] ?? null;
            if ($look === null) {
                continue;
            }

            if ($this->contrast->failures($look) !== []) {
                $findings['contrast'] = $this->lookFinding(self::BLOCKING, 'some_text_colours_are_too_close_to_what_they_are_written_on',
                    'open_the_look_panel_and_choose_colours_that_differ_more');
            }
            if ($this->contrast->glassIsTooClearIn($look) !== []) {
                $findings['glass'] = $this->lookFinding(self::WARNING, 'the_glass_is_so_clear_that_text_may_be_lost_over_a_busy_photo',
                    'raise_the_glass_opacity_in_the_look_panel');
            }
            if ($channel === ThemeVersion::CHANNEL_APP) {
                $findings['app'] = $this->lookFinding(self::WARNING, 'installed_app_versions_from_before_this_look_show_its_colours_without_glass_or_motion',
                    'customers_see_the_full_look_after_they_update_the_app');
            }
        }

        return array_values($findings);
    }

    /** @return array<string, mixed> */
    private function lookFinding(string $severity, string $reasonKey, string $fixKey): array
    {
        return [
            'severity' => $severity, 'section_id' => null, 'uuid' => null, 'type' => null, 'label' => 'look_and_motion', 'page' => 'home',
            'reason_key' => $reasonKey, 'fix_key' => $fixKey,
        ];
    }

    /**
     * A set that takes its discount off and holds a seller's product, whose price it leaves as it is.
     *
     * @param array<string, mixed> $settings
     */
    private function discountsAProductOfASeller(array $settings): bool
    {
        $terms = BundleOffers::termsOfASection(['settings' => $settings]);

        return BundleOffers::percentOf($settings) > 0 && app(BundleOffers::class)->productsOf($settings)
            ->contains(static fn (Product $product): bool => !BundleOffers::isGivenOnProductsOf(seller: $product->added_by, terms: $terms));
    }

    /** @param array<string, mixed> $settings */
    private function asksShopsToPay(array $settings): bool
    {
        return DiscountAgreements::areKept() && BundleOffers::percentOf($settings) > 0 && BundleOffers::termsOfASection(['settings' => $settings])?->asksTheShopToPay() === true
            && app(BundleOffers::class)->productsOf($settings)->contains('added_by', 'seller');
    }

    /**
     * A section limited to channels that nothing renders — visible in the builder, nowhere else.
     *
     * An empty or absent list means "every channel", which is the default and always reaches one.
     */
    private function reachesNoChannel(ThemeSection $section): bool
    {
        $channels = $section->channels ?? [];

        return $channels !== [] && array_intersect($channels, Channel::RENDERABLE) === [];
    }

    /** @return array<string, mixed> */
    private function finding(ThemeSection $section, string $severity, ?string $reasonKey, string $fixKey): array
    {
        return [
            'severity'   => $severity,
            'section_id' => $section->id,
            'uuid'       => $section->uuid,
            'type'       => $section->type,
            'label'      => $this->registry->types()[$section->type]['label'] ?? $section->type,
            'page'       => $section->page,
            'reason_key' => $reasonKey ?? 'this_section_will_not_appear',
            'fix_key'    => $fixKey,
        ];
    }
}
