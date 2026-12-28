@extends('layouts.admin.app')

@section('title', translate('theme_banners_as_displayed'))

@section('content')
    @php
        use App\Services\BannerService;
        use App\Services\Banner\BannersByTheirPlace;

        // The home page first: it is where most of the pictures stand. What is published is the shop, a draft waits below its page.
        $pages = collect($groups)->groupBy('page')->sortBy(fn ($sections, $page) => $page === 'home' ? 0 : 1);
        $hasBuilder = Route::has('admin.theme.builder.index');
    @endphp
    @inject('places', 'App\Services\Banner\BannersByTheirPlace')
    <x-k.area name="windows" script />
    <div class="content container-fluid k-banners">
        <x-k.page-header :title="translate('theme_banners_as_displayed')" :subtitle="translate('every_banner_the_theme_shows_arranged_exactly_as_the_storefront_lays_it_out_click_a_picture_to_edit_its_banner_or_open_its_section_in_the_builder')">
            @if ($hasBuilder)
                <x-slot:actions>
                    <x-k.button variant="primary" :href="route('admin.theme.builder.index')">{{ translate('Open_Theme_Builder') }}</x-k.button>
                </x-slot:actions>
            @endif
        </x-k.page-header>
        @include('admin-views.banner.partials._ways', ['open' => 'theme'])

        @if ($pages->isEmpty())
            <x-k.empty scene="shelf" :title="translate('the_theme_builder_shows_no_banner_sections_yet')">
                @if ($hasBuilder)
                    <x-slot:action><a href="{{ route('admin.theme.builder.index') }}" class="k-btn k-btn--secondary">{{ translate('Open_Theme_Builder') }}</a></x-slot:action>
                @endif
            </x-k.empty>
        @else
            <div class="k-walk">
                @foreach ($pages as $page => $sections)
                    @php
                        [$shown, $drafts] = $sections->partition(fn ($group) => $group['status'] === 'published');
                        $tall = $shown->sum(fn ($group) => ['hero_banner' => 280, 'banner_mosaic' => 430, 'split_banner' => 250, 'banner_strip' => 190][$group['type']] ?? 150);
                    @endphp
                    <section class="k-walk__page {{ $page === 'home' ? 'is-home' : '' }}" style="--k-rows: {{ max(1, (int) round(($tall + 120) / 270)) }}">
                        <header>
                            <h2>{{ translate($page) }}</h2>
                            @if ($hasBuilder)
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.theme.builder.index', ['page' => $page]) }}" title="{{ translate('open_this_section_in_the_builder') }}" aria-label="{{ translate('open_this_section_in_the_builder') }}: {{ translate($page) }}"><x-k.icon name="edit" :size="16" /></a>
                            @endif
                        </header>
                        @if ($shown->isNotEmpty())
                            <div class="k-window">
                                <div class="k-window__bar" aria-hidden="true"><svg viewBox="0 0 40 20"><path d="M20 10c4-7 16-9 16 0s-12 7-16 0S4 1 4 10s12 7 16 0Z" fill="none" stroke="currentColor" stroke-width="3" /></svg><i></i><i></i><i></i></div>
                                <div class="k-walk__shop">
                                    @foreach ($shown as $group)
                                        @include('admin-views.banner.partials._section-as-displayed')
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @if ($drafts->isNotEmpty())
                            <details class="k-walk__drafts" @if ($shown->isEmpty()) open @endif>
                                <summary>{{ translate('drafts') }}<span class="k-num">{{ $drafts->count() }}</span></summary>
                                <div class="k-walk__shop">
                                    @foreach ($drafts as $group)
                                        @include('admin-views.banner.partials._section-as-displayed')
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif

        {{-- The places the shop has of its own, without the studio: every banner stands here, and one that is not seen says why. --}}
        <section class="k-own-places">
            <h2 class="k-title">{{ translate('built_in_placements_outside_the_builder') }}</h2>
            @forelse ($placements as $group)
                <div class="k-rail is-row is-{{ BannersByTheirPlace::slug(place: $group['type']) }}" style="--k-shape: {{ $places->shapeOf(place: $group['type']) }}">
                    <header class="k-rail__head">
                        <h3>{{ $group['label'] }}</h3>
                        <p>{{ $group['where'] }}</p>
                    </header>
                    @if (!empty($group['dropped_by_theme']))
                        <x-k.word tone="warning">{{ translate('hidden_by_the_composed_home_page') }}@if ($hasBuilder) <a href="{{ route('admin.theme.builder.index', ['page' => 'home']) }}">{{ translate('add_its_section_in_the_builder') }}</a>@endif</x-k.word>
                    @endif
                    <div class="k-rail__wall">
                        @foreach ($group['cards'] as $index => $card)
                            <article class="k-frame {{ $card['published'] ? '' : 'is-off' }}">
                                <a class="k-frame__glass" href="{{ route('admin.banner.update', ['id' => $card['banner_id']]) }}" aria-label="{{ translate('edit_banner') }} #{{ $card['banner_id'] }}">
                                    @if (!empty($card['image']))
                                        <img src="{{ $card['image'] }}" alt="{{ $card['title'] ?? '' }}" loading="lazy">
                                    @else
                                        <span class="k-frame__none">{{ translate('no_image_yet') }}</span>
                                    @endif
                                    @unless ($card['published'])
                                        <span class="k-frame__off"><x-k.icon name="eye-off" :size="15" />{{ translate('unpublished_will_not_show') }}</span>
                                    @endunless
                                </a>
                                <p class="k-frame__said">
                                    @if ($group['shape'] === 'hero')<b>{{ translate('slide') }} <span class="k-num">{{ $index + 1 }}</span></b>
                                    @elseif (!empty($card['place']))<b>{{ $card['place'] }}</b>@endif
                                    @if (!empty($card['title']))<bdi>{{ $card['title'] }}</bdi>@endif
                                    <bdi class="k-num" dir="ltr">#{{ $card['banner_id'] }}</bdi>
                                </p>
                            </article>
                        @endforeach
                    </div>
                </div>
            @empty
                <x-k.empty scene="shelf" :title="translate('no_banners_created_yet')" />
            @endforelse
        </section>
    </div>
@endsection
