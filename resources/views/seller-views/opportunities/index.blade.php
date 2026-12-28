@extends('layouts.seller.app')

@section('title', translate('nav_opportunities'))

@php
    use App\Services\SellerCenter\Copy;

    $scenes = ['fast_sellers_at_stock_risk' => 'bottle_low', 'high_traffic_low_conversion' => 'bag_empty', 'priced_below_category_median' => 'ticket'];
@endphp

@section('content')
    <div class="k-chances">
        <x-k.page-header :title="translate('nav_opportunities')" :subtitle="Copy::line('detected_from_the_last_n_days_of_your_own_shop_data', ['days' => $windowDays])">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('seller.issues.index') }}"><x-k.icon name="alert" :size="16" /> {{ translate('nav_issue_center') }}</a></x-slot:actions>
        </x-k.page-header>

        @if ($state === 'empty')
            <x-k.empty scene="lipstick_chart" :title="translate('no_opportunities_detected')" :text="Copy::line('nothing_in_the_last_n_days_of_views_sales_and_prices_suggests_a_change_worth_making', ['days' => $windowDays])" />
        @else
            @foreach ($opportunities as $opportunity)
                <article @class(['k-pane k-chance', 'is-first' => $loop->first])>
                    <x-k.scene :name="$scenes[$opportunity['key']] ?? 'gift'" :height="$loop->first ? 148 : 108" />
                    <div class="k-chance__said">
                        <p class="k-chance__many">{{ translate('products') }}: <b class="k-num">{{ number_format($opportunity['count']) }}</b></p>
                        <h2>{{ $opportunity['title'] }}</h2>
                        <p>{{ $opportunity['evidence'] }}</p>
                        @if ($opportunity['action'] && $opportunity['action']['href'])
                            <a class="k-btn k-btn--{{ $loop->first ? 'primary' : 'secondary' }}" href="{{ $opportunity['action']['href'] }}">{{ $opportunity['action']['label'] }}</a>
                        @endif
                    </div>
                    <div class="k-chance__faces" aria-hidden="true">
                        @foreach (array_slice($opportunity['ids'], 0, 4) as $id)<img src="{{ getStorageImages(path: $pictures[$id] ?? null, type: 'backend-product') }}" alt="" width="78" height="94" loading="lazy">@endforeach
                    </div>
                </article>
            @endforeach
        @endif
    </div>
@endsection
