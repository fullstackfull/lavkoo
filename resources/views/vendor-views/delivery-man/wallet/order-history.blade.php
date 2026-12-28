@extends('layouts.vendor.app')

@section('title', translate('deliveries_of') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        $names = ['pending' => translate('pending'), 'confirmed' => translate('confirmed'), 'processing' => translate('packaging'), 'out_for_delivery' => translate('out_for_delivery'), 'delivered' => translate('delivered'), 'failed' => translate('Failed_To_Deliver'), 'returned' => translate('returned'), 'canceled' => translate('canceled')];
        $asksFor = requestString('search') !== '';
        $reader = getLanguageCode(country_code: getDefaultLanguage());
    @endphp
    <x-k.area name="team" />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        @include('vendor-views.delivery-man.partials._file')

        @if ($orders->total() > 0 || $asksFor)
            <div class="k-runs__ask">
                <h2>{{ translate('every_order_they_were_given') }}: <span class="k-num">{{ $orders->total() }}</span></h2>
                <form method="GET" role="search">
                    <div class="k-search"><x-k.icon name="search" :size="15" /><input type="search" name="search" class="k-input" value="{{ $searchValue }}" placeholder="{{ translate('search_by_order_no') }}" aria-label="{{ translate('search_by_order_no') }}"></div>
                </form>
            </div>
        @endif

        @if (count($orders) > 0)
            <ol class="k-runs" id="set-rows">
                @foreach($orders as $order)
                    @php
                        $steps = $order->orderStatusHistory->sortBy('id');
                        $left = $steps->where('status', 'out_for_delivery')->last()?->created_at;
                        $isGone = in_array($order['order_status'], ['failed', 'returned', 'canceled'], true);
                        $arrived = $order['order_status'] === 'delivered' ? $steps->where('status', 'delivered')->last()?->created_at : null;
                        $took = $left && $arrived && $arrived->greaterThan($left) ? $arrived->locale($reader)->diffForHumans($left, true) : null;
                    @endphp
                    <li @class(['k-run', 'is-gone' => $isGone, 'is-there' => $order['order_status'] === 'delivered', 'is-out' => $order['order_status'] === 'out_for_delivery'])>
                        <a class="k-run__no k-num" href="{{route('vendor.orders.details',$order['id'])}}" aria-label="{{ translate('order_no') }} {{ $order['id'] }}">{{$order['id']}}</a>
                        <x-k.state :status="$order['order_status']">{{ $names[$order['order_status']] ?? translate($order['order_status']) }}</x-k.state>
                        <div class="k-run__way" aria-hidden="true"><i></i><span></span><i></i></div>
                        <p>
                            @if ($took){{ translate('on_the_road_for') }} {{ $took }}
                            @elseif ($left){{ translate('left_the_shop') }} <time datetime="{{ $left }}">{{ dateForItsReaders($left, 'j M, g:i A') }}</time>
                            @elseif ($last = $steps->last()?->created_at)<time datetime="{{ $last }}">{{ dateForItsReaders($last, 'j M, g:i A') }}</time>
                            @else{{ translate('no_day_is_written_down') }}@endif
                        </p>
                        <button type="button" class="k-run__days order-status-history" aria-label="{{ translate('day_by_day') }}: {{ $order['id'] }}" data-id="{{ $order->id }}" data-toggle="modal" data-target="#exampleModalLong">{{ translate('day_by_day') }}</button>
                    </li>
                @endforeach
            </ol>
            @if ($orders->hasPages())
                <div class="k-pager">
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $orders->firstItem() }}–{{ $orders->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $orders->total() }}</span></span>
                    <div>{!! $orders->appends(request()->except('page'))->links() !!}</div>
                </div>
            @endif
        @else
            <x-k.empty :scene="$asksFor ? 'search_none' : 'van'" :title="$asksFor ? translate('no_order_with_this_number') : translate('they_were_given_no_order_yet')"
                       :text="$asksFor ? translate('only_orders_this_rider_was_given_are_searched') : translate('a_rider_is_given_an_order_on_the_page_of_the_order')" />
        @endif
    </div>

    <div class="modal fade k-dialog k-dialog--narrow" id="exampleModalLong" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ translate('order_history') }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content load-with-ajax"></div>
        </div>
    </div>
    <span id="order-status-url" data-url="{{ route('vendor.delivery-man.wallet.order-status-history', ['order' => ':id'] ) }}"></span>
@endsection

@push('script_2')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/wallet.js')}}"></script>
@endpush
