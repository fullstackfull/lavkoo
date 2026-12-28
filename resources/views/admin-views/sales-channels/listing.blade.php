{{-- Putting one of our products on a channel. Reached from the product form's channels card. Opening it calls no channel: everything here is what we already store. --}}
@extends('layouts.admin.app')

@section('title', translate('put_this_product_on_a_channel'))

@section('content')
    <x-k.area name="channels" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('put_this_product_on_a_channel')" :subtitle="$product?->name ?: ('#' . $productId)" :back="route('admin.sales-channels.products.index')" :back-label="translate('Products_&_Channels')">
            <x-slot:actions>
                <x-k.button icon="catalog" :href="route('admin.products.update', $productId)">{{ translate('back_to_the_product') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($productProblems !== [])
            <x-k.word tone="warning"><b>{{ translate('this_product_is_not_ready_for_any_channel_yet') }}</b>
                <ul>@foreach ($productProblems as $problem)<li>{{ $labels->problem($problem) }}</li>@endforeach</ul></x-k.word>
        @endif
        @if ($variantKey !== '')<p>{{ translate('showing_the_variant') }}: <bdi>{{ $variantKey }}</bdi></p>@endif

        @if ($rows === [])
            <x-k.empty scene="rings_apart" :title="translate('no_channel_accounts_yet')" :text="translate('add_a_channel_account_first')">
                <x-slot:action><x-k.button variant="primary" :href="route('admin.sales-channels.index')">{{ translate('Channels_Hub') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @else
            <div class="k-doors">
                <ul data-k-climb>
                    @foreach ($rows as $row)
                        <li><a href="#at-{{ $row['account']->id }}" @class(['is-asked' => $errors->getBag('draft_' . $row['account']->id)->any() || $errors->getBag('clearance_' . ($row['draft']->id ?? 0))->any() || $errors->getBag('publish_' . ($row['draft']->id ?? 0))->any(), 'is-there' => $row['listing']])>
                            <i aria-hidden="true"></i><b>{{ translate('sales_channel_' . $row['account']->channel) }}</b><small>{{ $labels->state($row['state']) }}</small></a></li>
                    @endforeach
                </ul>
                @foreach ($rows as $row)
                    @include('admin-views.sales-channels.partials._listing-draft', ['row' => $row, 'productId' => $productId, 'variantKey' => $variantKey, 'labels' => $labels])
                @endforeach
            </div>
        @endif

        <p class="k-underword">{{ translate('listing_screen_rules') }} @unless ($publishingEnabled){{ translate('listing_publishing_is_off_on_this_host') }}@endunless</p>
    </div>
@endsection
