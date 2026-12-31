@extends('layouts.seller.app')

@section('title', translate('nav_returns'))

@php
    use App\Services\SellerCenter\Moment;

    $names = ['open' => 'still_coming_back', 'all' => 'all', 'authorized' => 'still_with_the_customer', 'in_transit' => 'on_the_way_back', 'restocked' => 'back_on_the_shelf', 'received' => 'came_and_stays_off_the_shelf', 'rejected' => 'not_taken_back'];
@endphp

@section('content')
    <div class="k-post">
        <x-k.page-header :title="translate('nav_returns')" :subtitle="translate('goods_that_come_back_to_you_and_what_you_say_of_them_when_they_arrive')" />

        <x-k.data-view :searchable="false">
            <x-slot:quick>
                @foreach ($names as $part => $name)
                    <a class="k-quick" href="{{ route('seller.returns.index', ['view' => $part]) }}" @if ($view === $part) aria-current="true" @endif>{{ translate($name) }}</a>
                @endforeach
            </x-slot:quick>

            @if ($state === 'normal')
                <ol class="k-pile__same">
                    @foreach ($returns as $return)
                        @php $product = $goods[$return->product_id] ?? null; @endphp
                        <li class="k-pile__one is-slip">
                            <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="55" loading="lazy">
                            <div class="k-pile__said">
                                <h3><a href="{{ route('seller.returns.show', $return->id) }}" dir="auto">{{ $product?->getRawOriginal('name') ?? translate($return->product_id ? 'a_product_that_was_deleted' : 'the_whole_order') }}</a></h3>
                                <p>{{ translate('pieces') }}: <span class="k-num">{{ $return->qty }}</span>{{ translate('list_comma') }}<bdi class="k-num" dir="ltr">{{ $return->reference }}</bdi>{{ translate('list_comma') }}{{ Moment::day($return->created_at) }}</p>
                            </div>
                            <x-k.badge :tone="$return->isOpen() ? 'warning' : ($return->status === 'restocked' ? 'success' : 'neutral')">@include('seller-views.returns._state')</x-k.badge>
                            <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('seller.returns.show', $return->id) }}">{{ translate($return->isOpen() ? 'they_arrived' : 'view') }}</a>
                        </li>
                    @endforeach
                </ol>
                <x-slot:pager><x-sc.pager :paginator="$returns" /></x-slot:pager>
            @elseif ($state === 'no_results')
                <x-k.empty scene="parcel_open" :title="translate($view === 'open' ? 'no_goods_are_coming_back' : 'no_return_is_in_this_state')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.returns.index', ['view' => 'all']) }}">{{ translate('all_the_returns') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="parcel_open" :title="translate('nothing_ever_came_back')" :text="translate('a_return_opens_by_itself_when_a_refund_of_goods_is_approved')" />
            @endif
        </x-k.data-view>
    </div>
@endsection
