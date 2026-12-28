@extends($blogPlatform == 'app' ? 'web-views.blogs.blog-layouts' : 'layouts.front-end.app')

@section('title', translate('Popular_Blogs'))

@section('content')
    <x-lk.area name="journal" script />
    @include('web-views.blogs.partials._app-blog-preloader')

    <div class="container lk-journal" data-platform="{{ $blogPlatform }}">
        <header class="lk-journal__head">
            <a class="lk-journal__back" href="{{ route($blogListRoute, $blogKeeps) }}"><x-lk.icon name="chevron-start" directional />{{ translate('all_articles') }}</a>
            <h1>{{ translate('what_is_read_most') }}</h1>
        </header>
        @include('web-views.blogs.partials._subjects', ['here' => $popularBlogListRoute, 'searchId' => 'popular-search', 'found' => $popularBlogList->total()])

        @if ($popularBlogList->total() <= 0 && !empty(request('search')))
            @include('web-views.blogs.partials._no-result-found')
        @elseif ($popularBlogList->total() <= 0)
            @include('web-views.blogs.partials._no-blog-found')
        @endif

        <div class="lk-journal__order">
            @foreach ($popularBlogList as $blogItem)
                @include('web-views.blogs.partials._single-blog-card', ['blogItem' => $blogItem, 'as' => 'rank', 'place' => $popularBlogList->firstItem() + $loop->index])
            @endforeach
        </div>
        <x-lk.pager :pages="$popularBlogList" />
    </div>
@endsection
