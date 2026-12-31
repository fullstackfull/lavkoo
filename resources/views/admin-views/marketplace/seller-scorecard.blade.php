@extends('layouts.admin.app')

@section('title', translate('seller_scorecard'))

@php
    $pct = fn ($v) => percentInFigures(figure: number_format(((float) $v) * 100, 1));
@endphp

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_scorecard')" :subtitle="translate('fulfilment_cancellations_returns_refunds_rating_and_moderation_per_seller')" />

        @if ($sellers->isNotEmpty())
            <p class="k-marks-legend">
                <span><i class="is-here"></i>{{ translate('where_the_shop_stands') }}</span>
                <span><i class="is-watch"></i>{{ translate('watched_from_here') }}</span>
                <span><i class="is-risk"></i>{{ translate('at_risk_from_here') }}</span>
            </p>
        @endif
        <ol class="k-reports">
            @forelse ($sellers as $seller)
                @include('admin-views.marketplace.partials._report-of-a-shop', ['c' => $cards[$seller->id] ?? [], 'over' => $crossed[$seller->id] ?? []])
            @empty
                <li class="k-reports__none"><x-k.empty scene="door" :title="translate('no_sellers_found')" /></li>
            @endforelse
        </ol>
        @if ($paginator && $paginator->hasPages())
            <div class="mt-3">{{ $paginator->links() }}</div>
        @endif
    </div>
@endsection
