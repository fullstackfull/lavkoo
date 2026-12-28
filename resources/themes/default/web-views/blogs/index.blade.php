@extends($blogPlatform == 'app' ? 'web-views.blogs.blog-layouts' : 'layouts.front-end.app')

@section('title', translate('Blogs'))

@php($isFront = $blogList->currentPage() === 1 && $blogList->total() > 0 && !request('search') && !request('category') && !request('writer'))

@section('content')
    <x-lk.area name="journal" script />
    @include('web-views.blogs.partials._app-blog-preloader')

    <div class="container lk-journal" data-platform="{{ $blogPlatform }}">
        <header class="lk-journal__head">
            <h1>{{ $blogTitle != '' ? $blogTitle : translate('Blog') }}</h1>
            @if ($blogSubTitle)<p>{{ $blogSubTitle }}</p>@endif
        </header>

        @if ($blogList->total() > 0 || request('search') || request('category') || request('writer'))
            @include('web-views.blogs.partials._subjects', ['here' => $blogListRoute, 'searchId' => 'search', 'found' => $blogList->total()])
        @endif

        @if ($isFront)
            @include('web-views.blogs.partials._single-blog-card', ['blogItem' => $blogList->first(), 'as' => 'lead'])
            @if ($blogList->count() > 2)
                <div class="lk-journal__pair">
                    @foreach ($blogList->slice(1, 2) as $blogItem)
                        @include('web-views.blogs.partials._single-blog-card', ['blogItem' => $blogItem, 'as' => $loop->first ? 'tall' : 'wide'])
                    @endforeach
                </div>
            @endif
        @endif

        <div @class(['lk-journal__rest', 'is-alone' => request('search')])>
            <div class="lk-journal__rows">
                @if ($blogList->total() <= 0 && !empty(request('search')))
                    @include('web-views.blogs.partials._no-result-found')
                @elseif ($blogList->total() <= 0)
                    @include('web-views.blogs.partials._no-blog-found')
                @endif
                @foreach ($isFront ? $blogList->slice($blogList->count() > 2 ? 3 : 1) : $blogList as $blogItem)
                    @include('web-views.blogs.partials._single-blog-card', ['blogItem' => $blogItem, 'as' => 'row'])
                @endforeach
                <x-lk.pager :pages="$blogList" />
            </div>

            @if (!request('search'))
                <aside class="lk-journal__side">
                    @if (count($recentBlogList) > 0)
                        <section class="lk-journal__new">
                            <h2>{{ translate('Recent_Posts') }}</h2>
                            <ol>
                                @foreach ($recentBlogList as $blogItem)
                                    <li><a href="{{ route($blogDetailsRoute, ['slug' => $blogItem?->slug, ...$blogKeeps]) }}"><bdi dir="{{ directionOfWords(words: $blogItem?->title) }}">{{ $blogItem?->title }}</bdi></a><time datetime="{{ $blogItem->publish_date->toDateString() }}">{{ $blogItem->publish_date->diffForHumans() }}</time></li>
                                @endforeach
                            </ol>
                            <x-lk.button kind="text" :href="route($popularBlogListRoute, $blogKeeps)">{{ translate('what_is_read_most') }}</x-lk.button>
                        </section>
                    @endif
                    @include('web-views.blogs.partials._download-app-card')
                </aside>
            @endif
        </div>
    </div>
@endsection
