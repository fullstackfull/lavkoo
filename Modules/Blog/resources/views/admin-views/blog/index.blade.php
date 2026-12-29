@php
    use Modules\Blog\app\Services\WhatIsInTheMagazine;

    $isAskedFor = $state || $searchValue !== '' || $filters['publish_date'] !== '' || (!empty($filters['category_id']) && $filters['category_id'] != 'all');
    $isShut = $isAskedFor || $sorting->isAsked() || $blogs->currentPage() > 1;
    $liesOpen = $opening && !$isShut;
    $others = $liesOpen ? $blogs->getCollection()->reject(fn ($blog) => $blog->id === $opening->id)->values() : $blogs->getCollection();
    // Three stand beside each other; as many are laid out wide as the last row would miss, and three more in a long list.
    $printed = $others->where('is_published', 1)->pluck('id')->values();
    $howManyWide = (3 - count($others) % 3) % 3 + (count($others) > 8 ? 3 : 0);
    $wide = $howManyWide && count($printed) ? $printed->nth(max(1, intdiv(count($printed), $howManyWide)))->take($howManyWide)->all() : [];
@endphp
@extends('layouts.admin.app')

@section('title', translate('Blog'))

@section('content')
    <x-k.area name="magazine" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Blog')" :subtitle="translate('what_readers_find_and_what_is_still_being_written')">
            <x-slot:actions><x-k.button variant="primary" icon="edit" :href="route('admin.blog.add')">{{ translate('write_an_article') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        @include('blog::admin-views.blog.partials._blog-tab-menu')

        @include('blog::admin-views.blog.partials._open-magazine')

        <x-k.data-view :title="$isAskedFor ? translate('the_articles_you_asked_for') : ($liesOpen ? translate('the_other_articles') : translate('all_articles'))" :count="$isAskedFor ? $blogs->total() : null"
                       searchName="searchValue" :searchValue="$searchValue" :searchPlaceholder="translate('title_writer_or_category')" class="k-mag__view">
            @if (count($categories) > 0)
                <x-slot:quick>
                    @php $kept = array_filter(request()->except(['page', 'category_id']), 'is_scalar'); @endphp
                    <a class="k-quick" href="{{ route('admin.blog.view', $kept) }}" @if (!is_numeric($filters['category_id'])) aria-current="true" @endif>{{ translate('every_category') }}</a>
                    @foreach ($categories as $category)
                        <a class="k-quick" href="{{ route('admin.blog.view', ['category_id' => $category->id, ...$kept]) }}" @if ($filters['category_id'] == $category->id) aria-current="true" @endif dir="auto">{{ $category->nameForItsReaders() }}</a>
                    @endforeach
                </x-slot:quick>
            @endif
            <x-slot:actions>
                @if ($blogs->total() > 1)<x-k.sort-by :order="$sorting" :names="['date' => translate('Publish_Date'), 'reads' => translate('how_often_read'), 'title' => translate('title')]" />@endif
                <button type="button" @class(['k-btn k-btn--secondary', 'has-asked' => $filters['publish_date'] !== '']) data-bs-toggle="offcanvas" data-bs-target="#offcanvas-which-articles"><x-k.icon name="filter" :size="16" /> {{ translate('filter') }}</button>
            </x-slot:actions>

            @if (count($others) > 0)
                <div class="k-mag__articles">
                    @foreach ($others as $blog)
                        @include('blog::admin-views.blog.partials._article')
                    @endforeach
                </div>
            @elseif (count($blogs) > 0)
                <div class="k-mag__alone"><p>{{ translate('one_article_makes_a_beginning') }}</p><x-k.button variant="secondary" icon="edit" :href="route('admin.blog.add')">{{ translate('write_the_next_one') }}</x-k.button></div>
            @elseif ($isAskedFor)
                <x-k.empty scene="search_none" :title="translate('no_article_like_this')" :text="translate('ask_for_less_or_look_through_all_of_them')">
                    <x-slot:action><x-k.button variant="secondary" :href="route('admin.blog.view')">{{ translate('all_articles') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="shelf" :title="translate('currently_no_blog_available_in_this_state')" :text="translate('an_article_brings_readers_and_readers_find_products')">
                    @if(!request()->has('searchValue'))
                        <x-slot:action><x-k.button variant="primary" icon="edit" :href="route('admin.blog.add')">{{ translate('write_the_first_article') }}</x-k.button></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($blogs->hasPages())
                <x-slot:pager>{{ $blogs->links() }}</x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @include('blog::admin-views.blog.partials._blog-intro-section')
    @include('blog::admin-views.blog.partials._blog-filter-section')
@endsection
