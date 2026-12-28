@extends('layouts.admin.app')

@section('title', translate('banner_placement_guide'))

@section('content')
    @php
        use App\Services\BannerService;
        use App\Services\Banner\BannersByTheirPlace;

        $placements = [
            'Main Banner' => translate('home_page_top_slideshow'),
            'Main Section Banner' => translate('a_wide_strip_between_the_home_page_sections'),
            'Footer Banner' => translate('above_the_footer_on_the_home_page'),
            'Popup Banner' => translate('a_dialog_that_opens_over_the_home_page_on_the_first_visit'),
            'Home Promo Banner' => translate('a_promo_grid_on_the_home_page_that_belongs_to_no_category'),
            'Category Section Banner' => translate('directly_above_the_chosen_categorys_product_row_on_the_home_page'),
            'Category Banner' => translate('the_top_of_the_chosen_categorys_own_page_inherited_by_its_sub_categories'),
            'Brand Banner' => translate('the_top_of_the_chosen_brands_page_above_its_category_filters'),
            'Theme Banner' => translate('wherever_the_theme_builder_places_it'),
        ];
        // Only what this theme offers: a drawing of a place no banner can be made for is a promise the form breaks.
        $placements = array_intersect_key($placements, $bannerTypes);
        $grid = array_intersect(BannerService::GRID_TYPES, array_keys($placements));
        $drawn = collect($window)->pluck('seen')->filter()->map(fn ($banner) => getStorageImages(path: $banner->photo_full_url, type: 'backend-banner'))->values();
    @endphp
    @inject('specifications', 'App\Services\Media\MediaSpecifications')
    <x-k.area name="windows" script />
    <div class="content container-fluid k-banners">
        <x-k.page-header :title="translate('banner_placement_guide')" :subtitle="translate('touch_a_place_to_see_its_measures_and_what_hangs_there')">
            <x-slot:actions>
                <x-k.button variant="primary" icon="plus" :href="route('admin.banner.list') . '#new'">{{ translate('add_banner') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.banner.partials._ways', ['open' => 'guide'])

        <div class="k-blueprint" data-k-blueprint>
            <div class="k-blueprint__paper">
                @include('admin-views.banner.partials._plan', ['as' => 'guide'])
            </div>
            <div class="k-blueprint__places">
                @foreach ($placements as $place => $where)
                    @php
                        $placement = ['type' => $place];
                        $specification = $specifications->forBannerType($place);
                        $onPhones = $specifications->for($specification->phone);
                        $here = $window[$place];
                        $picture = $here['seen'] ? getStorageImages(path: $here['seen']->photo_full_url, type: 'backend-banner') : null;
                    @endphp
                    <article class="k-measure k-pane k-night k-stage" id="k-place-{{ BannersByTheirPlace::slug(place: $place) }}" @if (!$loop->first) hidden @endif>
                        <h2 class="k-title">{{ $bannerTypes[$place] }}</h2>
                        <p class="k-measure__where">{{ $where }}</p>
                        <div class="k-measure__drawn" style="--k-shape: {{ $places->shapeOf(place: $place) }}">
                            <span class="k-measure__across k-num">{{ $specification->width }}</span>
                            <span class="k-measure__down k-num">{{ $specification->height }}</span>
                            <div class="k-measure__frame">@if ($picture)<img src="{{ $picture }}" alt="" loading="lazy">@endif</div>
                        </div>
                        <dl class="k-measure__said">
                            <div><dt>{{ translate('size') }}</dt><dd><bdi dir="ltr">{{ $specification->size() }}</bdi><button type="button" class="k-round k-round--sm" data-k-copy="{{ $specification->size() }}" data-k-copied="{{ translate('copied') }}" aria-label="{{ translate('copy') }} {{ $specification->size() }}"><x-k.icon name="copy" :size="15" /></button></dd></div>
                            <div><dt>{{ translate('on_phones') }}</dt><dd><bdi dir="ltr">{{ $onPhones->size() }}</bdi><button type="button" class="k-round k-round--sm" data-k-copy="{{ $onPhones->size() }}" data-k-copied="{{ translate('copied') }}" aria-label="{{ translate('copy') }} {{ $onPhones->size() }}"><x-k.icon name="copy" :size="15" /></button></dd></div>
                            <div><dt>{{ translate('ratio') }}</dt><dd><bdi dir="ltr">{{ $specification->ratio() }}</bdi></dd></div>
                            @if (in_array($placement['type'], \App\Services\BannerService::GRID_TYPES))
                                <div><dt>{{ translate('banner_layout') }}</dt><dd>{{ translate('three_ways_below') }}</dd></div>
                            @endif
                            @if ($only = BannerService::REQUIRED_RESOURCE_TYPES[$place] ?? null)
                                <div><dt>{{ translate('it_opens') }}</dt><dd>{{ translate($only) }}</dd></div>
                            @endif
                            <div><dt>{{ translate('they_hang_now') }}</dt><dd>@if ($here['on'] + $here['off'] > 0)<a href="{{ route('admin.banner.list', ['searchValue' => $place]) }}"><span class="k-num">{{ $here['on'] }}</span></a>@else<span class="k-num">0</span>@endif</dd></div>
                        </dl>
                        <a class="k-btn k-btn--primary" href="{{ route('admin.banner.list', ['for' => $place]) }}#new">{{ translate('hang_a_banner_here') }}</a>
                    </article>
                @endforeach
            </div>
        </div>

        <section class="k-widths">
            <header>
                <h2 class="k-title">{{ translate('banner_layout') }}</h2>
                <p>{{ translate('the_grid_banner_types_ask_how_wide_each_banner_should_sit_priority_orders_them') }}</p>
                @if ($grid)<p class="k-widths__for">{{ implode(Session::get('direction') === 'rtl' ? '، ' : ', ', array_map(fn ($place) => $bannerTypes[$place], $grid)) }}</p>@endif
            </header>
            @foreach (['full', 'half', 'slider'] as $layout)
                <figure class="k-width is-{{ $layout }}">
                    <div class="k-width__drawn" aria-hidden="true">
                        @foreach (range(0, 2) as $at)<i>@if ($drawn->isNotEmpty())<img src="{{ $drawn[$at % $drawn->count()] }}" alt="" loading="lazy">@endif</i>@endforeach
                    </div>
                    <figcaption>
                        <h3>{{ translate($layout == 'full' ? 'full_width_row' : ($layout == 'half' ? 'half_width_beside_another' : 'inside_the_rotating_slider')) }}</h3>
                        <p>{{ translate($layout == 'full' ? 'the_banner_takes_the_whole_row' : ($layout == 'half' ? 'two_half_banners_share_one_row_a_lone_half_stays_half' : 'every_slider_banner_is_pooled_into_one_rotating_slot')) }}</p>
                    </figcaption>
                </figure>
            @endforeach
            <figure class="k-width is-phone">
                <div class="k-width__drawn" aria-hidden="true"><i>@if ($drawn->isNotEmpty())<img src="{{ $drawn->last() }}" alt="" loading="lazy">@endif</i><b></b><b></b></div>
                <figcaption>
                    <h3>{{ translate('mobile_app_image') }}</h3>
                    <p>{{ translate('any_banner_can_carry_a_second_phone_shaped_image_the_apps_use_it_and_fall_back_to_the_wide_one') }}</p>
                </figcaption>
            </figure>
        </section>
    </div>
@endsection
