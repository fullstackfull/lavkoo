@php
    use Modules\Blog\app\Services\WhichArticleComesFirst;

    $orderOf = fn (?array $kept): string => isset($kept['custom_sorting_status']) && $kept['custom_sorting_status'] == 1 ? ($kept['sort_by'] ?? 'most_clicked') : 'house';
    [$articlesNow, $categoriesNow] = [$orderOf($blogPriority), $orderOf($blogCategoryPriority)];
@endphp
@extends('layouts.admin.app')

@section('title', translate('order_of_the_blog'))

@section('content')
    <x-k.area name="magazine" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('order_of_the_blog')" :subtitle="translate('what_a_reader_meets_first_when_the_blog_opens')" />
        @include('blog::admin-views.blog.partials._blog-tab-menu')

        <div class="k-order" data-k-order>
            @include('blog::admin-views.blog.partials._order-of-the-articles')

            {{-- The first page of the blog as it will be printed: its lines follow the question beside them, the marks at its edge the other one. --}}
            <section class="k-order__page" aria-label="{{ translate('the_first_page_of_the_blog') }}">
                <div class="k-order__paper">
                    <header>
                        <h2 dir="auto">{{ (getWebConfig(name: 'blog_feature_title') ?? [])[getDefaultLanguage()] ?? '' ?: translate('Blog') }}</h2>
                        <p data-k-order-as data-k-now="{{ translate('as_readers_find_it_now') }}" data-k-then="{{ translate('as_readers_will_find_it_once_you_save') }}" role="status">{{ translate('as_readers_find_it_now') }}</p>
                    </header>
                    @if ($articles['all'])
                        <ol class="k-order__lines" data-k-order-list="blog_list_priority" data-k-says="{{ $articlesNow }}">
                            @foreach ($articles['first']->sortBy('places.' . $articlesNow) as ['thing' => $article, 'name' => $name, 'places' => $places])
                                <li data-k-places="{{ json_encode($places) }}" @if ($places[$articlesNow] > WhichArticleComesFirst::ON_THE_FIRST_PAGE) hidden @endif>
                                    <b class="k-num" data-k-place>{{ $places[$articlesNow] }}</b>
                                    <span class="k-order__called"><bdi>{{ $name }}</bdi>@if ($article->category)<small dir="auto">{{ $article->category->nameForItsReaders() }}</small>@endif</span>
                                    <i aria-hidden="true"></i>
                                    <span class="k-order__figure">
                                        <time data-k-figure="house" datetime="{{ $article->created_at }}">{{ dateForItsReaders(date: $article->created_at, format: 'j M Y') }}</time>
                                        <span data-k-figure="most_clicked">{{ $article->click_count ? countOf(of: 'time', count: (int) $article->click_count) : translate('not_read_yet') }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                        @if ($articles['all'] > WhichArticleComesFirst::ON_THE_FIRST_PAGE)
                            <p class="k-order__behind">{{ translate('on_the_pages_behind_this_one') }}: <b>{{ countOf(of: 'article', count: $articles['all'] - WhichArticleComesFirst::ON_THE_FIRST_PAGE) }}</b></p>
                        @endif
                    @else
                        <div class="k-order__bare">
                            <p>{{ translate('the_titles_stand_here_as_soon_as_readers_can_see_an_article') }}</p>
                            <a class="k-btn k-btn--quiet" href="{{ route('admin.blog.add') }}"><x-k.icon name="edit" :size="16" /> {{ translate('write_an_article') }}</a>
                        </div>
                    @endif
                </div>
                @if ($categories['all'])
                    <ol class="k-order__marks" data-k-order-list="blog_category_list_priority" data-k-says="{{ $categoriesNow }}" aria-label="{{ translate('categories') }}">
                        @foreach ($categories['first']->sortBy('places.' . $categoriesNow) as ['thing' => $category, 'name' => $name, 'places' => $places])
                            <li data-k-places="{{ json_encode($places) }}" @if ($places[$categoriesNow] > WhichArticleComesFirst::ON_THE_FIRST_PAGE) hidden @endif>
                                <bdi>{{ $name }}</bdi>
                                <small data-k-figure="most_clicked">{{ $category->click_count ? countOf(of: 'time', count: (int) $category->click_count) : translate('not_opened_yet') }}</small>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            @include('blog::admin-views.blog.partials._order-of-the-categories')
        </div>
    </div>
@endsection

@push('script')
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deal.js') }}"></script>
@endpush
