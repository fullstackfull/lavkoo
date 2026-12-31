@extends($blogPlatform == 'app' ? 'web-views.blogs.blog-layouts' : 'layouts.front-end.app')

@php
    $titleInASearch = \App\Services\Seo\WrittenForAPage::titleOf(shown: $blogData, row: $blogData->seoInfo, inColumn: 'title');
@endphp

@section('title', $titleInASearch ?: translate('Blog_Details'))

@push('css_or_js')
    @include(VIEW_FILE_NAMES['blog_seo_meta_content_partials'], ['metaContentData' => $blogData->seoInfo ?? new \Modules\Blog\app\Models\BlogSeo(), 'blogDetails' => $blogData])
@endpush

@php
    $address = route('frontend.blog.details', ['slug' => $blogData['slug'] ?? null]);
    $networks = ['whatsapp' => 'api.whatsapp.com/send?text=', 'x' => 'twitter.com/intent/tweet?text=', 'facebook' => 'facebook.com/sharer/sharer.php?u=', 'linkedin' => 'linkedin.com/shareArticle?mini=true&url='];
    $contents = array_filter($articleLinks, static fn (array $link): bool => trim($link['text']) !== '');
@endphp

@section('content')
    <x-lk.area name="journal" script />
    @include('web-views.blogs.partials._app-blog-preloader')

    <article class="container lk-article" data-platform="{{ $blogPlatform }}">
        <i class="lk-article__read" aria-hidden="true" data-lk-read></i>
        <header class="lk-article__head">
            @if (request('source') == 'draft')
                <x-lk.notice kind="warning">{{ translate('This_is_a_draft_copy.') }} {{ translate('It_has_not_been_published_yet.') }}</x-lk.notice>
            @endif
            @if ($blogData?->category?->name)
                <a class="lk-tale__of" href="{{ route($blogListRoute, ['category' => $blogData->category->name, ...$blogKeeps]) }}">{{ $blogData->category->name }}</a>
            @endif
            <h1>{{ $blogData['title'] ?? null }}</h1>
            <p class="lk-tale__by">
                @if ($blogData->writer)<a href="{{ route($blogListRoute, ['writer' => $blogData['writer'], ...$blogKeeps]) }}">{{ $blogData['writer'] }}</a>@endif
                <time>{{ dateForItsReaders(date: $blogData['publish_date'] ?? null, format: 'j F Y') }}</time>
                <span>{{ translate('it_is_read_in') }} {{ countOf(of: 'minute', count: \Modules\Blog\app\Services\Frontend\FrontendBlogService::minutesToRead($blogData['description'])) }}</span>
                <span>{{ translate('times_it_was_read') }} {{ $blogData['click_count'] ?? 0 }}</span>
            </p>
        </header>
        <div class="lk-article__picture">
            @if (($blogData['thumbnail_full_url']['status'] ?? 404) == 200)
                <img {{ sizedPicture(getStorageImages(path: $blogData['thumbnail_full_url'], type: 'wide-banner'), sizes: '(max-width: 767.98px) 100vw, 1600px') }} alt="{{ $blogData['title'] ?? null }}" width="1600" height="800" fetchpriority="high">
            @else
                <x-lk.drawn wide :seed="(int) $blogData['id']" />
            @endif
        </div>

        <div class="lk-article__body">
            @if (count($contents) > 0)
                <details class="lk-article__contents" open>
                    <summary>{{ translate('In_this_article') }}<x-lk.icon name="chevron-down" /></summary>
                    <ol>
                        @foreach ($contents as $link)
                            <li><a href="#{{ $link['id'] }}">{{ $link['text'] }}</a></li>
                        @endforeach
                    </ol>
                </details>
            @endif
            <div class="lk-article__text" dir="{{ directionOfWords(words: strip_tags((string) $updatedDescription)) }}">{!! $updatedDescription !!}</div>
            <div class="lk-article__share">
                <b>{{ translate('Share_this_article') }}</b>
                @foreach ($networks as $network => $share)
                    <a href="javascript:" class="share-on-social-media" data-action="{{ $address }}" data-social-media-name="{{ $share }}" aria-label="{{ translate('Share_this_article') }} {{ $network }}"><i class="is-{{ $network }}" aria-hidden="true"></i></a>
                @endforeach
                <button type="button" data-lk-copy="{{ $address }}" data-said="{{ translate('the_link_is_copied') }}" aria-label="{{ translate('copy_the_link') }}"><x-lk.icon name="link" /></button>
            </div>
        </div>

        @if ($blogPlatform == 'web')
            @include('web-views.blogs.partials._download-app-card')
        @endif

        @if (count($popularBlogList) > 0)
            <section class="lk-article__next">
                <header><h2>{{ translate('read_this_next') }}</h2><x-lk.button kind="line" small :href="route($popularBlogListRoute, $blogKeeps)">{{ translate('what_is_read_most') }}</x-lk.button></header>
                <div class="lk-article__stories">
                    @foreach ($popularBlogList as $blogItem)
                        @include('web-views.blogs.partials._single-blog-card', ['blogItem' => $blogItem, 'as' => 'tall'])
                    @endforeach
                </div>
            </section>
        @endif
    </article>
@endsection
