@extends('layouts.front-end.app')

@section('title', translate('all_Brands'))

@push('css_or_js')
    <meta property="og:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="og:url" content="{{url()->current()}}">
    <meta property="twitter:title" content="@include('web-views.partials._name-of-the-page')"/>
    <meta property="twitter:url" content="{{ url()->current() }}">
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
    @php($__word = is_string(request('search')) ? trim(request('search')) : '')
    <div class="container lk-find">
        @include('web-views.products.partials._doors-head', [
            'title' => translate('brands'), 'count' => $brands->total(), 'address' => route('brands'), 'field' => 'search', 'word' => $__word, 'asks' => translate('Search_Brands'), 'kept' => ['letter' => $letter],
            'order' => is_string(request('order_by')) ? request('order_by') : '', 'orders' => ['' => translate('Default'), 'asc' => translate('name_from_a_to_z'), 'desc' => translate('name_from_z_to_a')],
        ])

        @if (count($letters) > 5)
            <nav class="lk-letters" aria-label="{{ translate('brands_by_their_first_letter') }}">
                <a href="{{ route('brands', array_filter(['order_by' => is_string(request('order_by')) ? request('order_by') : null])) }}" @if ($letter === null) aria-current="true" @endif>{{ translate('all') }}</a>
                @foreach ($letters as $__one)
                    <a href="{{ route('brands', array_filter(['letter' => $__one, 'order_by' => is_string(request('order_by')) ? request('order_by') : null])) }}" @if ((string) $__one === $letter) aria-current="true" @endif>{{ $__one }}</a>
                @endforeach
            </nav>
        @endif

        @if (count($brands) > 0)
            {{-- Ivory plates on a wall, laid like bricks. A mark was drawn for paper, so a plate stays ivory by night. --}}
            <ul class="lk-wall">
                @foreach ($brands as $brand)
                    <li>
                        <a class="lk-wall__plate" href="{{ route('brand-products', ['slug' => $brand->wordInItsAddress()]) }}">
                            <img {{ sizedPicture(getStorageImages(path: $brand->image_full_url, type: 'brand'), sizes: '160px') }} alt="" width="160" height="160" @if ($loop->index > 8) loading="lazy" @endif decoding="async">
                            <span dir="auto">{{ $brand->name }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <x-lk.pager class="lk-list__pages" :pages="$brands" />
        @else
            <x-lk.empty scene="search_none" :title="$__word !== '' ? strtr(translate('nothing_was_found_for_a_word'), [':word' => $__word]) : translate('There_is_no_brands')">
                @if ($__word !== '')<x-lk.button kind="main" :href="route('brands')">{{ translate('all_Brands') }}</x-lk.button>@endif
            </x-lk.empty>
        @endif
    </div>
@endsection
