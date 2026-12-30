@extends('layouts.front-end.app')

@section('title', translate('all_Categories'))

@push('css_or_js')
    <meta property="og:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="og:url" content="{{url()->current()}}">
    <meta property="twitter:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="twitter:url" content="{{url()->current()}}">
    @if (\App\Services\Seo\PictureOnASharedLink::isTheUploadedLogo($robotsMetaContentData ?? $web_config['default_meta_content'] ?? null))
        <meta property="og:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="og:description" content="{{ $web_config['meta_description'] }}">
        <meta property="twitter:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="twitter:card" content="summary_large_image"/>
        <meta property="twitter:description" content="{{ $web_config['meta_description'] }}">
    @endif
@endpush

@section('content')
    <x-lk.area name="browse" script />
    <x-lk.area name="street" />
    @php
        $__word = is_string(request('search')) ? trim(request('search')) : '';
        $__shownAtOnce = 5;
    @endphp
    <div class="container lk-find">
        @include('web-views.products.partials._doors-head', ['title' => translate('Categories'), 'count' => count($categories), 'address' => route('categories'), 'field' => 'search', 'word' => $__word, 'asks' => translate('Search_Categories')])

        @if (count($categories) > 0)
            {{-- An arcade: every department is a niche on the same floor. One that holds departments of its own is wider, and they are written on its wall. --}}
            <div class="lk-arcade">
                @foreach ($categories as $category)
                    @php($__address = route('category-products', ['slug' => $category->wordInItsAddress()]))
                    <section @class(['lk-bay', 'is-wide' => $category->childes->isNotEmpty()])>
                        <x-lk.arch class="lk-bay__niche" :href="$__address" :src="getStorageImages(path: $category->icon_full_url, type: 'category')" :width="400" :height="500" :early="$loop->index < 2" tabindex="-1" aria-hidden="true" />
                        @if ($category->childes->isNotEmpty())
                            <ul class="lk-bay__wall">
                                @foreach ($category->childes->take($__shownAtOnce) as $child)
                                    <li><a href="{{ route('category-products', ['slug' => $child->wordInItsAddress()]) }}" dir="auto">{{ $child['name'] }}</a></li>
                                @endforeach
                                @if ($category->childes->count() > $__shownAtOnce)<li><a class="is-all" href="{{ $__address }}">{{ translate('show_all') }}: <bdi>{{ $category->childes->count() }}</bdi></a></li>@endif
                            </ul>
                        @endif
                        <div class="lk-bay__said">
                            <h2 dir="auto"><a href="{{ $__address }}">{{ $category['name'] }}</a></h2>
                            @if ($category['product_count'] > 0)<p>{{ translate('products') }}: <bdi>{{ $category['product_count'] }}</bdi></p>@endif
                        </div>
                    </section>
                @endforeach
            </div>
        @else
            <x-lk.empty scene="search_none" :title="$__word !== '' ? strtr(translate('nothing_was_found_for_a_word'), [':word' => $__word]) : translate('There_is_no_category')">
                @if ($__word !== '')<x-lk.button kind="main" :href="route('categories')">{{ translate('all_categories') }}</x-lk.button>@endif
            </x-lk.empty>
        @endif
    </div>
@endsection
