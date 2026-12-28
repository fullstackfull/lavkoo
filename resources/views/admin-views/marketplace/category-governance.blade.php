@extends('layouts.admin.app')

@section('title', translate('category_governance'))

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('category_governance')" :subtitle="translate('a_category_without_its_own_rules_follows_the_shop')" />

        @if ($categories->isEmpty())
            <x-k.empty scene="shelf" :title="translate('no_categories_found')" />
        @else
            <div class="k-boughs" id="governanceAccordion">
                <p class="k-boughs__root">
                    <span>{{ translate('the_rule_of_the_whole_shop') }}</span>
                    @if ($globalReturnDays > 0)
                        <b><span>{{ translate('goods_come_back_within') }}</span> <span class="k-num">{{ $globalReturnDays }}</span> {{ translate('days') }}</b>
                    @else
                        <b>{{ translate('goods_do_not_come_back') }}</b>
                    @endif
                </p>
                <ol>
                    @foreach ($categories as $category)
                        @include('admin-views.marketplace.partials._bough', ['gov' => $governance[$category->id] ?? null])
                    @endforeach
                </ol>
            </div>
        @endif
    </div>
@endsection
