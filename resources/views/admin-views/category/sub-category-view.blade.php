@extends('layouts.admin.app')

@section('title', translate('sub_Categories'))

@section('content')
    @php
        $isAsked = requestString('searchValue') !== '' || request()->hasAny(['categories', 'sort_by']);
        $kept = array_filter(request()->only(['searchValue', 'sort_by', 'categories', 'old_categories']));
    @endphp
    <x-k.area name="catalogue" script />
    <div class="content container-fluid k-garden">
        <x-k.page-header :title="translate('sub_Categories')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.sub-category.export', $kept) }}"><x-k.icon name="download" /> {{ translate('export') }}</a>
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('Add_Sub_Category') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-garden__head">
            @include('admin-views.category.partials._heights', ['height' => 1])
            <div class="k-tree-search">
                <form action="{{ url()->current() }}" method="GET" role="search" class="k-search">
                    @foreach (Arr::wrap(request('categories')) as $asked)
                        @if (is_scalar($asked))<input type="hidden" name="categories[]" value="{{ $asked }}">@endif
                    @endforeach
                    @if (requestString('sort_by') !== '')<input type="hidden" name="sort_by" value="{{ requestString('sort_by') }}">@endif
                    <x-k.icon name="search" :size="15" />
                    <input type="search" name="searchValue" class="k-input" value="{{ requestString('searchValue') }}" placeholder="{{ translate('search_by_sub_category') }}" aria-label="{{ translate('search_by_sub_category') }}">
                </form>
                <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="offcanvas" data-bs-target="#offcanvasSubCatFilter"><x-k.icon name="filter" /> {{ translate('Filter') }}@if ($howMany = count(Arr::wrap(request('categories'))) + (int) request()->filled('sort_by')) <b class="k-num k-filter-count">{{ $howMany }}</b>@endif</button>
            </div>
        </div>

        @include('admin-views.category.partials._maker', ['height' => 1, 'action' => route('admin.sub-category.store'), 'open' => $errors->any() || $heights[1] === 0])

        @if ($categories->isNotEmpty())<ol class="k-branches k-pane">
            @foreach ($categories->getCollection()->groupBy('parent_id') as $twigs)
                @php $above = $twigs->first()->parent; @endphp
                <li class="k-branch">
                    @if ($above)
                        <a class="k-branch__from" href="{{ route('admin.category.update', ['id' => $above['id']]) }}">
                            <span class="k-branch__arch"><img src="{{ getStorageImages(path: $above->icon_full_url, type: 'backend-category') }}" alt="" loading="lazy"></span>
                            <strong dir="auto">{{ $above['defaultname'] }}</strong>
                            <small>{{ translate('sub_Categories') }}: <b class="k-num">{{ $above['childes_count'] }}</b></small>
                        </a>
                    @else
                        <div class="k-branch__from"><span class="k-branch__arch"></span><strong>{{ translate('category_not_found') }}</strong></div>
                    @endif
                    <ul class="k-twigs">
                        @foreach ($twigs as $category)
                            <li class="k-twig">
                                @include('admin-views.category.partials._leaf-picture')
                                <h3 class="k-twig__name"><a href="{{ route('admin.category.update', ['id' => $category['id']]) }}" dir="auto">{{ $category['defaultname'] }}</a> <small class="k-num" data-k-tip="{{ translate('ID') }}">#{{ $category['id'] }}</small></h3>
                                <div class="k-twig__facts">
                                <p class="k-twig__fact">{{ translate('priority') }}: <b class="k-num">{{ $category['priority'] }}</b></p>
                                <p class="k-twig__fact">@if ($category['childes_count'])<a href="{{ route('admin.sub-sub-category.view', ['under' => $category['id']]) }}">{{ translate('third_level') }}: <b class="k-num">{{ $category['childes_count'] }}</b></a>@endif</p>
                                <p class="k-twig__fact">{{ translate('products') }}: <b class="k-num">{{ number_format($category['sub_category_product_count']) }}</b></p>
                                </div>
                                <div class="k-twig__ways">
                                    <a class="k-round k-round--small" href="{{ route('admin.sub-sub-category.view', ['under' => $category['id']]) }}#new" aria-label="{{ translate('add_a_third_level') }}: {{ $category['defaultname'] }}" data-k-tip="{{ translate('add_a_third_level') }}"><x-k.icon name="plus" :size="16" /></a>
                                    <a class="k-round k-round--small" href="{{ route('admin.category.update', ['id' => $category['id']]) }}" data-k-edit aria-label="{{ translate('Edit') }}: {{ $category['defaultname'] }}" data-k-tip="{{ translate('Edit') }}"><x-k.icon name="edit" :size="16" /></a>
                                    @include('admin-views.category.partials._leave', ['products' => $category['sub_category_product_count'], 'thirds' => $category['childes_count'], 'picture' => category_icon_url($category), 'above' => $above['defaultname'] ?? ''])
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ol>@endif

        @if ($categories->isEmpty() && $isAsked)
            @include('admin-views.category.partials._nothing', ['all' => route('admin.sub-category.view')])
        @endif
        @include('admin-views.category.partials._pages')
    </div>

    @include('admin-views.category.offcanvas._subcategory-filter')
    @include('admin-views.category.partials._leaving', ['height' => 1, 'action' => route('admin.sub-category.delete')])
@endsection
