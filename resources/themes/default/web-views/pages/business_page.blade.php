@extends('layouts.front-end.app')

@section('sentence', \App\Services\Seo\BeginningOfAText::inPlainWords($businessPage?->description))
@section('title', nameForItsReaders($businessPage?->said('title')))

@php($otherPages = collect($web_config['business_pages'] ?? [])->where('slug', '!=', $businessPage?->slug))

@section('content')
    <x-lk.area name="pages" script />
    <article class="container lk-told">
        <header class="lk-told__head">
            <h1>{{ nameForItsReaders($businessPage?->said('title')) }}</h1>
            <div class="lk-told__picture">
                @if (($businessPage?->banner_full_url['status'] ?? 404) == 200)
                    <img {{ sizedPicture(getStorageImages(path: $businessPage?->banner_full_url, type: 'business-page'), sizes: '(max-width: 767.98px) 100vw, 1240px') }} alt="" width="1240" height="420" fetchpriority="high">
                @else
                    <x-lk.drawn wide :seed="(int) $businessPage?->id" />
                @endif
            </div>
        </header>

        @if (!empty($businessPage?->description))
            <div class="lk-told__body">
                <nav class="lk-told__contents" aria-label="{{ translate('in_this_page') }}" data-lk-contents="#told" hidden><b>{{ translate('in_this_page') }}</b><ol></ol></nav>
                <div class="lk-prose" id="told" dir="{{ directionOfWords(words: strip_tags((string) $businessPage?->description)) }}">{!! $businessPage?->description !!}</div>
            </div>
        @endif

        @if ($otherPages->isNotEmpty())
            <nav class="lk-told__others" aria-label="{{ translate('more_pages_of_the_shop') }}">
                <b>{{ translate('more_pages_of_the_shop') }}</b>
                @foreach ($otherPages as $otherPage)
                    <a href="{{ businessPageUrl(slug: $otherPage['slug']) }}">{{ nameForItsReaders($otherPage->said('title')) }}</a>
                @endforeach
            </nav>
        @endif
    </article>
@endsection
