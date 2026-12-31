<?php

namespace App\Services\Theme;

use App\Services\Profiles\ProfileSections;
use App\Services\Profiles\ProfileTrends;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\Components\ContainerAreas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Whether a section will actually appear on the storefront, and — when it will not — why.
 *
 * The storefront is right to skip a section that has nothing to show: a coupon strip with no live
 * coupon, a vendor showcase with no shop chosen, a stories row whose cards carry no image. Opening
 * a padded band with nothing inside it reads as a broken page.
 *
 * What was missing is the other half. In the builder those sections looked exactly like the ones
 * that work: added, visible, sitting in the structure panel, and invisible on the site with no
 * explanation anywhere. A merchant then either believes the theme is broken or, worse, believes
 * the section is there. Eight of the thirty-three could end up in that state.
 *
 * So the rule lives here once. The storefront asks "does this render" with what it has already
 * resolved — no second query on a page a customer is waiting for — and the builder asks "why not"
 * and gets a sentence and the fix. One rule, two readers, and a test that holds them together.
 */
class SectionReadiness
{
    /** It will render. */
    public const READY = 'ready';
    /** Nothing has been chosen yet: the merchant has to pick something. */
    public const NEEDS_CHOICE = 'needs_choice';
    /** Configured correctly, but the shop currently has nothing for it to show. */
    public const NO_CONTENT = 'no_content';
    /** It renders, but the moment has passed for today. */
    public const NOT_NOW = 'not_now';

    public function __construct(private readonly SectionDataResolver $data)
    {
    }

    /**
     * The storefront's question, answered from what it has already resolved.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<int, mixed>  $blocks   blocks that survived the content filter
     * @param  array<string, mixed>  $resolved  the section's own data, already fetched by the view
     */
    public function willRender(string $type, array $settings, array $blocks, array $resolved): bool
    {
        return match ($type) {
            'flash_deal' => !empty($resolved['deal']),
            'category_showcase' => !empty($resolved['showcase']),
            'vendor_slider' => !empty($resolved['vendors']),
            'vendor_showcase' => !empty($resolved['vendorShowcase']),
            'identity_rail' => !empty($resolved['people']) || !empty($resolved['lists']),
            'identity_feature' => !empty($resolved['person']),
            'deal_of_the_day' => !empty($resolved['dealOfTheDay']),
            'featured_deal', 'clearance_sale' => !empty($resolved['offerProducts']),
            'coupon_strip' => !empty($resolved['coupons']),
            'brand_directory' => !empty($resolved['brandsByLetter']),
            'product_slider', 'editorial_collection' => !empty($resolved['sliderProducts']),
            'bundle' => !empty($resolved['bundle']),
            'blog_posts' => !empty($resolved['posts']),
            'shipping_cutoff' => !empty($resolved['secondsLeft']),
            'stats_bar', 'interest_tiles', 'stories', 'branches', 'before_after', 'product_tabs', 'price_tiles' => $blocks !== [],
            'brand_showcase' => !empty($resolved['brandShowcase']),
            'trending_searches' => !empty($resolved['searchTerms']),
            'recently_viewed' => !empty($resolved['seenProducts']),
            'app_download' => !empty($resolved['appStores']),
            default => $this->hasWhatItNeeds($type, $settings, $blocks, $resolved),
        };
    }

    /**
     * What a definition says its component cannot be drawn without (`needs`):
     *   settings          one of these settings of its own says something
     *   every             each of these does
     *   blocks            a card with one of these filled in
     *   products          the setting that names its products, and at least one of them is on sale here
     *   picks             the setting of its cards that does
     *   until             the setting that holds its last moment, where it goes with it
     */
    private function hasWhatItNeeds(string $type, array $settings, array $blocks, array $resolved): bool
    {
        $needs = $this->needsOf($type);
        $isPicking = isset($needs['products']) || isset($needs['picks']);

        return (!isset($needs['settings']) || array_filter(array_intersect_key($settings, array_flip($needs['settings']))) !== [])
            && $this->saysAll(keys: $needs['every'] ?? [], settings: $settings)
            && (!isset($needs['blocks']) || $this->cardsOf($type, $blocks) !== [])
            && (!$isPicking || count($resolved['picked'] ?? []) > 0)
            && (!isset($needs['until']) || ($settings['when_over'] ?? 'hide') !== 'hide' || !$this->isOver($settings[$needs['until']] ?? null))
            && ($type !== 'social_links' || count($resolved['accounts'] ?? []) > 0);
    }

    /** @param  list<string>  $keys */
    private function saysAll(array $keys, array $settings): bool
    {
        return array_filter($keys, static fn (string $key): bool => trim((string) ($settings[$key] ?? '')) === '') === [];
    }

    /** The cards of a section that carry what its definition asks of them. */
    public function cardsOf(string $type, array $blocks): array
    {
        if ($type === ContainerAreas::SECTION) {
            return ContainerAreas::of($blocks) === [] ? [] : $blocks;
        }

        $wanted = $this->needsOf($type)['blocks'] ?? [];

        return $wanted === [] ? $blocks : $this->data->blocksWithContent($blocks, either: $wanted);
    }

    /** The products a definition says its section or its cards name, in their order. */
    public function pickedFor(string $type, array $settings, array $blocks): Collection
    {
        $needs = $this->needsOf($type);
        $ofCards = $needs['picks'] ?? $needs['looks_up'] ?? null;
        $ids = $ofCards !== null
            ? array_map(static fn (array $block): string => (string) ($block['settings'][$ofCards] ?? ''), $blocks)
            : (isset($needs['products']) ? explode(',', (string) ($settings[$needs['products']] ?? '')) : []);

        return $this->data->pickedProducts(implode(',', array_unique(array_filter($ids))), limit: 24);
    }

    public function isOver(?string $moment): bool
    {
        return $moment !== null && $moment !== '' && Carbon::parse($moment)->isPast();
    }

    private function needsOf(string $type): array
    {
        return ComponentLibrary::sections()[$type]['needs'] ?? [];
    }

    /**
     * The builder's question: will this appear, and if not, what does the merchant do about it.
     *
     * Resolves for itself, because the builder is an admin screen where one extra query is worth a
     * merchant not having to publish a page to find out whether a section works.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array{state: string, reason_key: ?string}
     */
    public function verdict(string $type, array $settings, array $blocks): array
    {
        try {
            return $this->decide($type, $settings, $blocks);
        } catch (\Throwable) {
            // A readiness check that fails must never be read as "this section is broken": the
            // check is what broke, and the section may be perfectly fine.
            return $this->ready();
        }
    }

    // -----------------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array{state: string, reason_key: ?string}
     */
    private function decide(string $type, array $settings, array $blocks): array
    {
        if (($settings[PageSubject::FROM] ?? null) === PageSubject::THE_PAGE) {
            return $this->ready();
        }

        return match ($type) {
            'flash_deal' => $this->data->flashDeal(isset($settings['deal_id']) ? (int) $settings['deal_id'] : null) !== null
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_flash_deal_is_running_so_this_section_stays_hidden_until_one_is'),

            'category_showcase' => empty($settings['category_id'])
                ? $this->missing(self::NEEDS_CHOICE, 'choose_a_category_for_this_section_to_have_something_to_show')
                : ($this->data->categoryShowcase($settings) !== null
                    ? $this->ready()
                    : $this->missing(self::NO_CONTENT, 'the_chosen_category_has_no_published_products_yet')),

            'vendor_slider' => $this->data->vendors((int) ($settings['limit'] ?? 8), $settings['shop_ids'] ?? null)->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_vendor_shop_is_available_to_show'),

            'vendor_showcase' => empty($settings['shop_id'])
                ? $this->missing(self::NEEDS_CHOICE, 'choose_a_vendor_for_this_section_to_have_something_to_show')
                : ($this->data->vendorShowcase($settings) !== null
                    ? $this->ready()
                    : $this->missing(self::NO_CONTENT, 'the_chosen_vendor_has_no_published_products_yet')),

            'identity_rail' => app(ProfileSections::class)->hasSomebody($settings)
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, in_array($settings['order'] ?? null, ProfileTrends::ORDERS, true)
                    ? 'nobody_reaches_the_number_yet_or_this_order_is_turned_off_in_the_settings_of_the_people'
                    : 'no_profile_is_published_yet_or_the_profiles_are_turned_off'),

            'identity_feature' => empty($settings['profile_id'])
                ? $this->missing(self::NEEDS_CHOICE, 'choose_whom_to_show_for_this_section_to_have_something_to_show')
                : (app(ProfileSections::class)->feature($settings) !== null
                    ? $this->ready()
                    : $this->missing(self::NO_CONTENT, 'no_profile_is_published_yet_or_the_profiles_are_turned_off')),

            'deal_of_the_day' => $this->data->dealOfTheDay() !== null
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'set_a_deal_of_the_day_in_promotion_for_this_section_to_appear'),

            'featured_deal' => $this->data->featuredDealProducts((int) ($settings['limit'] ?? 10))->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_featured_deal_campaign_is_running'),

            'clearance_sale' => $this->data->clearanceProducts((int) ($settings['limit'] ?? 10))->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_product_is_on_clearance_right_now'),

            'coupon_strip' => $this->data->coupons((int) ($settings['limit'] ?? 4))->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_coupon_is_live_right_now'),

            'bundle' => ContentSource::picked($settings['product_ids'] ?? null)->ids === []
                ? $this->missing(self::NEEDS_CHOICE, 'pick_at_least_two_products_for_the_bundle')
                : ($this->data->bundle($settings) !== null
                    ? $this->ready()
                    : $this->missing(self::NO_CONTENT, 'the_chosen_products_are_no_longer_available')),

            'blog_posts' => $this->data->blogPosts((int) ($settings['limit'] ?? 3))->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_blog_post_has_been_published_yet'),

            'shipping_cutoff' => $this->data->shippingCutoff((string) ($settings['cutoff'] ?? '16:00')) !== null
                ? $this->ready()
                : $this->missing(self::NOT_NOW, 'todays_cut_off_time_has_passed_so_this_appears_again_tomorrow_morning'),

            'product_slider', 'editorial_collection' => $this->sourceVerdict(ContentSource::fromSettings($settings, defaultLimit: 8)),

            'category_grid' => $this->data->categories((int) ($settings['limit'] ?? 12), $settings['category_ids'] ?? null)->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_category_is_available_to_show'),

            'brand_slider', 'brand_directory' => $this->data->brands((int) ($settings['limit'] ?? 12))->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_brand_is_available_to_show'),

            'testimonials' => $this->data->testimonials((int) ($settings['limit'] ?? 3), (int) ($settings['min_rating'] ?? 4))->isNotEmpty()
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_review_meets_the_minimum_rating_yet'),

            'store_banner' => $this->data->dashboardBanners((string) ($settings['banner_type'] ?? 'Main Banner'), (int) ($settings['limit'] ?? 6)) !== []
                ? $this->ready()
                : $this->missing(self::NO_CONTENT, 'no_banner_of_this_type_is_published_in_promotion_banners'),

            'brand_showcase' => empty($settings['brand_id'])
                ? $this->missing(self::NEEDS_CHOICE, 'choose_a_brand_for_this_section_to_have_something_to_show')
                : ($this->data->brandShowcase($settings) !== null
                    ? $this->ready()
                    : $this->missing(self::NO_CONTENT, 'the_chosen_brand_has_no_published_products_yet')),

            // Both of these are drawn from what the shop has measured, so "nothing yet" is a real
            // and temporary state rather than a misconfiguration — and saying which it is matters:
            // one is fixed by waiting, the other by installing analytics.
            'trending_searches' => match (true) {
                $this->data->searchTerms(settings: $settings, blocks: $blocks)->isNotEmpty() => $this->ready(),
                ($settings['terms_from'] ?? 'customers') === 'written' => $this->missing(self::NEEDS_CHOICE, 'write_a_phrase_for_this_section_to_have_something_to_show'),
                default => $this->missing(self::NO_CONTENT, 'no_search_has_been_rolled_up_yet_this_fills_in_once_customers_search'),
            },

            'offer_calendar' => $this->cardsOf($type, $blocks) !== [] && OfferCalendar::shown(settings: $settings, offers: $this->cardsOf($type, $blocks)) === []
                ? $this->missing(self::NOT_NOW, 'every_offer_written_here_is_over')
                : $this->needsVerdict($type, $settings, $blocks),

            'recently_viewed' => $this->missing(self::NOT_NOW, 'this_shows_each_visitor_their_own_history_so_it_is_empty_until_they_have_one'),

            // Nothing to link to is not something the merchant can fix from the theme: the app's
            // store listings live in the deep-link settings, so the badge points there.
            'app_download' => app(\App\Services\DeepLink\AppLinkService::class)->storeUrl('android') !== null
                || app(\App\Services\DeepLink\AppLinkService::class)->storeUrl('ios') !== null
                    ? $this->ready()
                    : $this->missing(self::NEEDS_CHOICE, 'add_the_app_store_links_in_settings_deep_links_for_this_section_to_have_somewhere_to_send_people'),

            // Block-driven sections are nothing but their blocks.
            'stats_bar', 'interest_tiles', 'stories', 'branches', 'before_after', 'hero_banner',
            'promotional_banner', 'split_banner', 'banner_mosaic', 'footer_columns',
            'product_tabs', 'price_tiles' => $this->blockVerdict($type, $blocks),

            default => $this->needsVerdict($type, $settings, $blocks),
        };
    }

    /** @return array{state: string, reason_key: ?string} */
    private function needsVerdict(string $type, array $settings, array $blocks): array
    {
        $needs = $this->needsOf($type);
        $resolved = ['picked' => $this->pickedFor($type, $settings, $blocks), 'accounts' => $type === 'social_links' ? $this->data->socialAccounts() : []];

        return match (true) {
            $this->hasWhatItNeeds($type, $settings, $blocks, $resolved) => $this->ready(),
            $type === 'social_links' => $this->missing(self::NO_CONTENT, 'the_shop_has_no_accounts_yet_they_are_added_in_its_settings'),
            isset($needs['blocks']) && $this->cardsOf($type, $blocks) === [] => $this->missing(self::NEEDS_CHOICE, $blocks === [] ? 'add_at_least_one_card_to_this_section' : 'the_cards_in_this_section_have_no_content_yet'),
            isset($needs['until']) && !empty($settings[$needs['until']]) => $this->missing(self::NOT_NOW, 'the_moment_it_counts_down_to_has_passed'),
            isset($needs['products']) && empty($settings[$needs['products']]) => $this->missing(self::NEEDS_CHOICE, 'pick_the_products_this_section_should_show'),
            isset($needs['settings']) && !array_filter(array_intersect_key($settings, array_flip($needs['settings']))) => $this->missing(self::NEEDS_CHOICE, 'fill_in_what_this_section_should_say_or_show'),
            !$this->saysAll(keys: $needs['every'] ?? [], settings: $settings) => $this->missing(self::NEEDS_CHOICE, 'fill_in_what_this_section_should_say_or_show'),
            default => $this->missing(self::NO_CONTENT, 'the_chosen_products_are_no_longer_available'),
        };
    }

    /**
     * Why a product rail is empty, told apart from whether it is.
     *
     * The three ways a rail comes up empty need three different sentences: a source scoped to a
     * category nobody chose, a manual source with nothing picked, and a properly configured source
     * the shop currently has no products for. Only the last is something the merchant waits out;
     * the first two they fix in the panel they are already looking at.
     *
     * @return array{state: string, reason_key: ?string}
     */
    private function sourceVerdict(ContentSource $source): array
    {
        if ($source->needsSubject()) {
            return $this->missing(self::NEEDS_CHOICE, $source->kind === 'brand'
                ? 'choose_a_brand_for_this_section_to_have_something_to_show'
                : 'choose_a_category_for_this_section_to_have_something_to_show');
        }

        if ($source->isManual() && $source->ids === []) {
            return $this->missing(self::NEEDS_CHOICE, 'pick_the_products_this_section_should_show');
        }

        return $this->data->productsFrom($source)->isNotEmpty()
            ? $this->ready()
            : $this->missing(self::NO_CONTENT, 'this_product_source_returns_nothing_at_the_moment');
    }

    /**
     * @param  array<int, array<string, mixed>>  $blocks
     * @return array{state: string, reason_key: ?string}
     */
    private function blockVerdict(string $type, array $blocks): array
    {
        $withContent = match ($type) {
            'stories' => $this->data->blocksWithContent($blocks, either: ['image', 'video']),
            'product_tabs' => $this->data->blocksWithContent($blocks, required: ['label']),
            'branches' => $this->data->blocksWithContent($blocks, required: ['title']),
            'before_after' => $this->data->blocksWithContent($blocks, required: ['image', 'after']),
            default => $blocks,
        };

        if ($withContent !== []) {
            return $this->ready();
        }

        return $this->missing(
            self::NEEDS_CHOICE,
            $blocks === []
                ? 'add_at_least_one_card_to_this_section'
                : 'the_cards_in_this_section_have_no_content_yet',
        );
    }

    /** @return array{state: string, reason_key: ?string} */
    private function ready(): array
    {
        return ['state' => self::READY, 'reason_key' => null];
    }

    /** @return array{state: string, reason_key: ?string} */
    private function missing(string $state, string $reasonKey): array
    {
        return ['state' => $state, 'reason_key' => $reasonKey];
    }
}
