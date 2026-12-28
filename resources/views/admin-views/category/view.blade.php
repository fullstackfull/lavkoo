@extends('layouts.admin.app')

@section('title', translate('categories'))

@section('content')
    @php
        $isAsked = requestString('searchValue') !== '';
        [$shown, $held] = $categories->getCollection()->partition(fn ($category) => $category['home_status'] == 1);
    @endphp
    <x-k.area name="catalogue" script />
    <div class="content container-fluid k-garden">
        <x-k.page-header :title="translate('categories')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.category.export', ['searchValue' => request('searchValue')]) }}"><x-k.icon name="download" /> {{ translate('export') }}</a>
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('Add_Category') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-garden__head">
            @include('admin-views.category.partials._heights', ['height' => 0])
            @include('admin-views.category.partials._search')
        </div>

        @include('admin-views.category.partials._maker', ['height' => 0, 'action' => route('admin.category.store'), 'open' => $errors->any() || ($heights[0] === 0)])

        @if ($shown->isNotEmpty() || (!$isAsked && $categories->currentPage() === 1 && $heights[0] > 0))
            <section class="k-arcade k-pane k-night" aria-labelledby="k-arcade-lit">
                <header class="k-arcade__head">
                    <h2 id="k-arcade-lit">{{ translate('seen_on_the_home_page') }}</h2>
                    <p>{{ translate('the_lowest_number_stands_first') }}</p>
                </header>
                <ol class="k-arcade__bays">
                    @foreach ($shown as $category)
                        @include('admin-views.category.partials._bay')
                    @endforeach
                    @if ($shown->isEmpty())
                        <li class="k-bay k-bay--empty"><button type="button" class="k-bay__arch" data-k-make><x-k.icon name="plus" :size="26" /><span>{{ translate('Add_Category') }}</span></button></li>
                    @endif
                </ol>
            </section>
        @endif

        @if ($held->isNotEmpty())
            <section class="k-arcade k-arcade--held" aria-labelledby="k-arcade-held">
                <header class="k-arcade__head">
                    <h2 id="k-arcade-held">{{ translate('not_on_the_home_page') }}</h2>
                    <p>{{ translate('the_customer_still_finds_them_in_the_menu_and_the_search') }}</p>
                </header>
                <ol class="k-arcade__bays">
                    @foreach ($held as $category)
                        @include('admin-views.category.partials._bay')
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($categories->isEmpty() && $isAsked)
            @include('admin-views.category.partials._nothing', ['all' => route('admin.category.view')])
        @endif

        @include('admin-views.category.partials._pages')
    </div>

    @include('admin-views.category.partials._leaving', ['height' => 0, 'action' => route('admin.category.delete'), 'places' => $neighbours])
@endsection
