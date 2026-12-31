@use('App\Services\Theme\Components\ComponentLibrary')
@use('App\Services\Theme\Experience\ExperienceStyles')
@use('App\Services\Theme\OfferCalendar')
{{-- Storefront renderer for the visual Theme Builder's home sections (Phase 1 theme system).
     Renders the published version's sections when a merchant has composed any; when sectionsFor()
     returns null (no published theme, or no home sections) this outputs nothing and the theme's own
     hardcoded home is shown unchanged — the compatibility shim the builder was designed around.

     Every read goes through SectionDataResolver: a view that queries is a view that can 500 the
     shop, and this file already did once. The band, the heading and the row every section has are
     styled in the look (_sections.scss), what only some wear in its areas `home`, `offers` and `story`, which
     are asked for where a section of the kind stands on the page. --}}
@php
    // Which composed page this is. Defaults to home, because that is what every existing caller
    // renders; a custom page passes its own slug and gets the same shell, the same partials and the
    // same data resolution — one renderer, however many pages a merchant makes.
    $__pageSlug = $__pageSlug ?? 'home';
    $__sections = $__sections ?? app(\App\Services\Theme\StorefrontThemeRenderer::class)->sectionsFor($__pageSlug);
    $__look = app(\App\Services\Theme\StorefrontThemeRenderer::class)->publishedGlobalSettings(app(\App\Services\Theme\ThemeManager::class))['experience'] ?? null;
    $__startingPadding = app(\App\Services\Theme\SectionRegistry::class)->commonSchema()['padding_top']['default'];
    $__resolver = app(\App\Services\Theme\SectionDataResolver::class);
    $__ready = app(\App\Services\Theme\SectionReadiness::class);
    $__where = app(\App\Services\Theme\SectionDestination::class);
    $__placeholder = dynamicAsset(path: 'public/assets/lavkoo/placeholders/none.svg');
@endphp

@if (!empty($__sections))
@php
    $__worn = ComponentLibrary::worn(sections: $__sections);
    // What only stands below the first screen does not hold the first paint back: its sheet comes beside it.
    $__soon = ComponentLibrary::worn(sections: array_slice(array_filter($__sections, static fn (array $section): bool => ($section['settings']['visible'] ?? true) !== false), 0, 3));
    // Flash deals already rendered on this page. Only one deal can be active at a time (the
    // dashboard deactivates the rest), so a second automatic section would otherwise repeat the
    // first one instead of moving on to the next deal.
    $__shownDeals = [];
    // One query for the whole page: every card draws its heart from this list.
    $__wishlisted = $__resolver->wishlistedProductIds();
@endphp
@if ($__worn['sells'])<x-lk.area name="home" script :later="!$__soon['sells']" />@endif
@if ($__worn['offers'])<x-lk.area name="offers" script :later="!$__soon['offers']" />@endif
@if ($__worn['tells'])<x-lk.area name="story" script :later="!$__soon['tells']" />@endif
@if ($__worn['hands'])<x-lk.area name="hands" script :later="!$__soon['hands']" />@endif
@if ($__worn['says'])<x-lk.area name="words" :later="!$__soon['says']" />@endif
<div class="theme-builder-sections ml-sections">
    @foreach ($__sections as $__section)
        @php
            $type = $__section['type'] ?? null;
            $s = $__section['settings'] ?? [];
            $blocks = $__resolver->blockCards($__section['blocks'] ?? []);
            $pt = (int) ($s['padding_top'] ?? 56);
            $pb = (int) ($s['padding_bottom'] ?? 56);
            $bg = $s['background'] ?? null;
            $full = ($s['width'] ?? 'container') === 'full';
            $gap = (int) ($s['gap'] ?? 16);
            $cols = max(1, (int) ($s['columns'] ?? 4));
            $align = in_array($s['alignment'] ?? 'start', ['center', 'end'], true) ? $s['alignment'] : 'start';
            $headStyle = in_array($s['heading_style'] ?? 'standard', ['editorial', 'compact'], true)
                ? $s['heading_style'] : 'standard';
            // Campaign overlays have no row id; their uuid keeps the DOM id and the breakpoint
            // CSS selector from colliding with a stored section that happens to share the index.
            $sectionKey = 'tbs-' . ($__section['id'] ?? $__section['uuid'] ?? $loop->index);
            $height = isset($s['height']) && $s['height'] !== '' && $s['height'] !== null ? (int) $s['height'] : null;
            // In a look, a section that kept the padding every section starts with stands as far from the next as the theme says.
            $breathes = static fn (int $padding): string => $__look !== null && $padding === $__startingPadding ? 'calc(var(--lk-section) / 2)' : "{$padding}px";
            $measures = "padding-top:{$breathes($pt)};--tb-pt:{$breathes($pt)};padding-bottom:{$breathes($pb)};--tb-cols:{$cols};--tb-gap:{$gap}px;"
                . ($height !== null ? "--tb-h:{$height}px;" : '');
            $wrapStyle = $bg ? "background:{$bg};" : '';
            $breakpointCss = theme_section_breakpoint_css(settings: $s, selector: '#' . $sectionKey);
            // Written on the element, these outrank what the section says for a tablet or a phone. A theme without a look keeps them there, as it was published.
            if ($__look !== null) {
                $measures .= ExperienceStyles::sectionMeasures(settings: $s);
                $wrapStyle = $bg && ($s['frame'] ?? 'theme') === 'box' ? "--tb-bg:{$bg};" : $wrapStyle;
                $breakpointCss = "#{$sectionKey}{{$measures}}{$breakpointCss}";
            } else {
                $wrapStyle = $measures . $wrapStyle;
            }
            // Where this section's heading link leads, from the same object the app is told. A
            // rail scoped to one category leads to that category, not to the whole catalogue.
            $viewAllUrl = $__where->urlFor($type, $s);

            // Sections whose whole content comes from the catalogue are resolved BEFORE the
            // wrapper is opened: with nothing to draw they must not leave a padded empty band on
            // the page, which reads as a broken gap rather than an absent section.
            $deal = $type === 'flash_deal'
                ? $__resolver->flashDeal((int) ($s['deal_id'] ?? 0) ?: null, $__shownDeals)
                : null;
            $showcase = $type === 'category_showcase' ? $__resolver->categoryShowcase($s) : null;
            $vendors = $type === 'vendor_slider'
                ? $__resolver->vendors((int) ($s['limit'] ?? 8), $s['shop_ids'] ?? null)
                : collect();
            $vendorShowcase = $type === 'vendor_showcase' ? $__resolver->vendorShowcase($s) : null;
            $people = $type === 'identity_rail' ? app(\App\Services\Profiles\ProfileSections::class)->rail($s) : null;
            $person = $type === 'identity_feature' ? app(\App\Services\Profiles\ProfileSections::class)->feature($s) : null;
            $dotd = $type === 'deal_of_the_day' ? $__resolver->dealOfTheDay() : null;
            $offerProducts = match ($type) {
                'featured_deal' => $__resolver->featuredDealProducts((int) ($s['limit'] ?? 10)),
                'clearance_sale' => $__resolver->clearanceProducts((int) ($s['limit'] ?? 10)),
                default => collect(),
            };
            $coupons = $type === 'coupon_strip' ? $__resolver->coupons((int) ($s['limit'] ?? 4)) : collect();
            // Resolved out here so the readiness gate can see it: a slider whose source yields
            // nothing must not open a titled empty band on the page.
            $sliderProducts = in_array($type, ['product_slider', 'editorial_collection'], true) ? $__resolver->products($s) : collect();
            $set = $type === 'bundle' ? $__resolver->bundle($s) : null;
            $posts = $type === 'blog_posts' ? $__resolver->blogPosts((int) ($s['limit'] ?? 3)) : collect();
            $secondsLeft = $type === 'shipping_cutoff' ? $__resolver->shippingCutoff((string) ($s['cutoff'] ?? '16:00')) : null;
            $brandShowcase = $type === 'brand_showcase' ? $__resolver->brandShowcase($s) : null;
            $searchTerms = $type === 'trending_searches'
                ? $__resolver->searchTerms(settings: $s, blocks: $__section['blocks'] ?? [])
                : collect();
            $seenProducts = $type === 'recently_viewed' ? $__resolver->recentlyViewed((int) ($s['limit'] ?? 8)) : collect();
            $appStores = $type === 'app_download'
                ? array_filter([
                    'android' => app(\App\Services\DeepLink\AppLinkService::class)->storeUrl('android'),
                    'ios' => app(\App\Services\DeepLink\AppLinkService::class)->storeUrl('ios'),
                ])
                : [];
            // Block-driven sections are nothing but their blocks: one whose blocks carry no
            // content yet would open a padded band with nothing inside it.
            $rawBlocks = match ($type) {
                'stories' => $__resolver->blocksWithContent($__section['blocks'] ?? [], either: ['image', 'video']),
                // A tab with no label is a button with no name; content-filtered here so a
                // section whose every tab is blank never reaches the page as an empty band.
                'product_tabs' => $__resolver->blocksWithContent($__section['blocks'] ?? [], required: ['label']),
                'branches' => $__resolver->blocksWithContent($__section['blocks'] ?? [], required: ['title']),
                'before_after' => $__resolver->blocksWithContent($__section['blocks'] ?? [], required: ['image', 'after']),
                'offer_calendar' => OfferCalendar::shown(settings: $s, offers: $__ready->cardsOf($type, $__section['blocks'] ?? [])),
                default => $__ready->cardsOf($type, $__section['blocks'] ?? []),
            };
            $brandsByLetter = $type === 'brand_directory' ? $__resolver->brandsByLetter((int) $s['limit']) : collect();
            $picked = $__ready->pickedFor($type, $s, $rawBlocks);
            $accounts = $type === 'social_links' ? $__resolver->socialAccounts() : collect();
        @endphp

        {{-- One rule, asked once. It used to be eleven @continue lines here and nothing anywhere
             else, so a section that would never render looked identical in the builder to one that
             works. SectionReadiness holds the rule now; the builder asks the same object WHY, and a
             test holds the two answers together. Nothing is re-queried: what the view already
             resolved is handed over. --}}
        @continue(($s['visible'] ?? true) === false || !ComponentLibrary::draws(type: $type))
        @continue(!$__ready->willRender($type, $s, $rawBlocks, [
            'deal' => $deal,
            'showcase' => $showcase,
            'vendors' => $vendors->all(),
            'vendorShowcase' => $vendorShowcase,
            'people' => $people === null ? [] : $people['cards']->all(),
            'lists' => $people === null ? [] : $people['lists']->all(),
            'person' => $person,
            'dealOfTheDay' => $dotd,
            'offerProducts' => $offerProducts->all(),
            'coupons' => $coupons->all(),
            'bundle' => $set,
            'posts' => $posts->all(),
            'secondsLeft' => $secondsLeft,
            'brandShowcase' => $brandShowcase,
            'searchTerms' => $searchTerms->all(),
            'seenProducts' => $seenProducts->all(),
            'appStores' => $appStores,
            'sliderProducts' => $sliderProducts->all(),
            'picked' => $picked,
            'brandsByLetter' => $brandsByLetter->all(),
            'accounts' => $accounts,
        ]))

        @php
            // Recorded only for a section that will actually render: a HIDDEN flash-deal section
            // consuming the running deal was blanking every visible one after it.
            if ($deal) { $__shownDeals[] = $deal['id']; }
        @endphp
        @if ($breakpointCss)<style>{!! $breakpointCss !!}</style>@endif
        {{-- The section reports itself when it comes into view. Whether anyone scrolled this far
             is the one thing the server cannot know and the one thing that decides an order. --}}
        @php
            // What this section reports itself as: stored sections by id, campaign overlays as
            // campaign-{id} — one key per campaign, short enough for the beacon, so a campaign's
            // reach lands in the same impression pipeline as everything else.
            $__analyticsId = $__section['id']
                ?? (preg_match('/^campaign-(\d+)-/', (string) ($__section['uuid'] ?? ''), $__campaignMatch)
                    ? 'campaign-' . $__campaignMatch[1]
                    : null);
            // The picture a page opens with begins at the top of the window, under the glass of the bar.
            $__runsUnderTheBar = $loop->first && ($__opens ?? true) && $type === 'hero_banner' && $rawBlocks !== [] && ($s['frame'] ?? 'theme') !== 'box';
        @endphp
        <section id="{{ $sectionKey }}" class="tbs tbs-{{ $type }} tbs-align-{{ $align }} tbs-head-{{ $headStyle }}{{ $__runsUnderTheBar ? ' is-opening' : '' }}{{ in_array((int) ($s['columns_mobile'] ?? 0), [0, 2], true) ? ' is-in-pairs' : '' }}" style="{{ $wrapStyle }}"
                 data-tb-section="{{ $__section['id'] ?? '' }}"
                 @if (!empty($s['only_in_an_empty_basket'])) data-only-in-an-empty-basket @endif
                 @foreach (ExperienceStyles::sectionAttributes(settings: $s) as $lookAttribute => $lookValue) {{ $lookAttribute }}="{{ $lookValue }}" @endforeach
                 @if (!empty($__analyticsId))
                     data-analytics-view="section_viewed"
                     data-analytics-type="theme_section"
                     data-analytics-id="{{ $__analyticsId }}"
                     @if (!empty($__section['experiment']['key']))
                         data-analytics-experiment="{{ $__section['experiment']['key'] }}:{{ $__section['experiment']['variant'] }}"
                     @endif
                 @endif>
            <div class="{{ $full ? 'container-fluid px-0' : 'container' }} {{ ($s['width'] ?? '') === 'narrow' ? 'is-narrow' : '' }}">
                {{-- One partial per section type, resolved by name.

                     This was a single 1,244-line switch: every type's markup in one file, so
                     editing one rail meant scrolling past thirty-six others, and a mistake in any
                     of them broke the whole page rather than one section. A section whose type has no
                     partial never reaches here.

                     Everything the partials read is in scope here: $s, $blocks and the resolved
                     data above, exactly as it was inside the switch. --}}
                @include(ComponentLibrary::viewOf(type: $type))
            </div>
        </section>
    @endforeach
</div>
@endif
