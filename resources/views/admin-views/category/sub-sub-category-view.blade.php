@extends('layouts.admin.app')

@section('title', translate('sub_Sub_Categories'))

@section('content')
    @php $isAsked = requestString('searchValue') !== '' || $under; @endphp
    <x-k.area name="catalogue" script />
    <div class="content container-fluid k-garden">
        <x-k.page-header :title="translate('sub_Sub_Categories')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.sub-sub-category.export', array_filter(['searchValue' => requestString('searchValue'), 'under' => $under['id'] ?? null])) }}"><x-k.icon name="download" /> {{ translate('export') }}</a>
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('Add_Sub_Sub_Category') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-garden__head">
            @include('admin-views.category.partials._heights', ['height' => 2])
            @include('admin-views.category.partials._search')
        </div>

        @include('admin-views.category.partials._maker', ['height' => 2, 'action' => route('admin.sub-sub-category.store'), 'open' => $errors->any() || $heights[2] === 0])

        @if ($under)
            <p class="k-garden__only"><span>{{ translate('only_under') }}</span> <strong dir="auto">{{ $under['defaultname'] }}</strong> <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.sub-sub-category.view') }}">{{ translate('show_all_categories') }}</a></p>
        @endif

        <ol class="k-boughs">
            @foreach ($categories->getCollection()->groupBy(fn ($category) => (int) $category->parent?->parent_id) as $leaves)
                @php $main = $leaves->first()->parent?->parent; @endphp
                <li class="k-pane k-bough">
                    @if ($main)
                        <a class="k-bough__from" href="{{ route('admin.category.update', ['id' => $main['id']]) }}"><img src="{{ getStorageImages(path: $main->icon_full_url, type: 'backend-category') }}" alt="" loading="lazy"><strong dir="auto">{{ $main['defaultname'] }}</strong></a>
                    @else
                        <div class="k-bough__from"><strong>{{ translate('category_not_found') }}</strong></div>
                    @endif
                    <div class="k-bough__columns">
                        @foreach ($leaves->groupBy('parent_id') as $ofOne)
                            @php $sub = $ofOne->first()->parent; @endphp
                            <section class="k-column">
                                <h3>@if ($sub)<a href="{{ route('admin.category.update', ['id' => $sub['id']]) }}" dir="auto">{{ $sub['defaultname'] }}</a>@else{{ translate('sub_category_not_found') }}@endif</h3>
                                <ul>
                                    @foreach ($ofOne as $category)
                                        <li class="k-leaf">
                                            @include('admin-views.category.partials._leaf-picture')
                                            <div>
                                                <h4 class="k-twig__name"><a href="{{ route('admin.category.update', ['id' => $category['id']]) }}" dir="auto">{{ $category['defaultname'] }}</a> <small class="k-num" data-k-tip="{{ translate('ID') }}">#{{ $category['id'] }}</small></h4>
                                                <p class="k-twig__fact k-leaf__facts"><span>{{ translate('priority') }}: <b class="k-num">{{ $category['priority'] }}</b></span> <span>{{ translate('products') }}: <b class="k-num">{{ number_format($category['sub_sub_category_product_count']) }}</b></span></p>
                                            </div>
                                            <div class="k-twig__ways">
                                                <a class="k-round k-round--small" href="{{ route('admin.category.update', ['id' => $category['id']]) }}" data-k-edit aria-label="{{ translate('Edit') }}: {{ $category['defaultname'] }}" data-k-tip="{{ translate('Edit') }}"><x-k.icon name="edit" :size="16" /></a>
                                                @include('admin-views.category.partials._leave', ['products' => $category['sub_sub_category_product_count'], 'picture' => category_icon_url($category), 'above' => $sub])
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    </div>
                </li>
            @endforeach
        </ol>

        @if ($categories->isEmpty() && $isAsked)
            @include('admin-views.category.partials._nothing', ['all' => route('admin.sub-sub-category.view')])
        @endif
        @include('admin-views.category.partials._pages')
    </div>

    @include('admin-views.category.partials._leaving', ['height' => 2, 'action' => route('admin.sub-sub-category.delete')])
@endsection
