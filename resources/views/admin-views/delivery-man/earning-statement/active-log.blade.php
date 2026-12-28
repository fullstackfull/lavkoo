@extends('layouts.admin.app')

@section('title', translate('the_road_of_the_rider') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    @php
        $stretchNames = ['today' => translate('left_today'), 'yesterday' => translate('left_yesterday'), 'week' => translate('days_ago_within_a_week'), 'longer' => translate('longer_than_a_week')];
        $underway = $parcels->flatten(1)->count();
        $stops = ['pending' => translate('pending'), 'confirmed' => translate('confirmed'), 'processing' => translate('packaging'), 'out_for_delivery' => translate('out_for_delivery'), 'delivered' => translate('delivered')];
        $ends = ['failed' => translate('Failed_To_Deliver'), 'returned' => translate('returned'), 'canceled' => translate('canceled')];
        $asksFor = requestString('searchValue') !== '';
    @endphp
    <x-k.area name="team" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('their_file')" :back="route('admin.delivery-man.list')" :backLabel="translate('delivery_men')" />

        <div class="k-riders-file">
            @include('admin-views.delivery-man.partials._pass')
            <div class="k-riders-file__page">
                @include('admin-views.delivery-man.pages-inline-menu')

                <section class="k-carries">
                    <h2>{{ translate('orders_with_them_now') }}: <span class="k-num">{{ $underway }}</span></h2>
                    @if ($underway)
                        <ol>
                            @foreach ($stretchNames as $stretch => $stretchName)
                                @php $here = $parcels->get($stretch, collect()); @endphp
                                <li class="is-{{ $stretch }}">
                                    <div>
                                        @foreach ($here as $parcel)
                                            <a href="{{ route('admin.orders.details', ['id' => $parcel->id]) }}" data-k-tip="{{ translate('order_no') }} {{ $parcel->id }}: {{ translate('left_the_shop') }} {{ dateForItsReaders($parcel->left_at, 'j M') }}" aria-label="{{ translate('order_no') }} {{ $parcel->id }}"></a>
                                        @endforeach
                                    </div>
                                    <p><b class="k-num">{{ $here->count() }}</b> <span>{{ $stretchName }}</span></p>
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <p>{{ translate('they_have_no_order_on_them_now') }}</p>
                    @endif
                </section>

                <x-k.data-view :title="translate('every_order_they_were_given')" :count="$orders->total()" searchName="searchValue"
                               :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_order_no')">
                    <x-slot:actions>
                        <x-k.button variant="ghost" icon="download" :href="route('admin.delivery-man.order-history-log-export',['id'=>$deliveryMan->id,'type'=>'log','searchValue'=>request('searchValue')])">{{ translate('export') }}</x-k.button>
                    </x-slot:actions>
                    @if (count($orders) > 0)
                        <table class="k-table k-table--folds k-trips">
                            <thead>
                            <tr>
                                <th class="k-cell--key">{{ translate('order_no') }}</th>
                                <th class="k-cell--grows">{{ translate('how_far_it_came') }}</th>
                                <th class="k-cell--state">{{ translate('current_status') }}</th>
                                <th class="k-cell--do"><span class="visually-hidden">{{ translate('history') }}</span></th>
                            </tr>
                            </thead>
                            <tbody id="set-rows">
                            @foreach ($orders as $order)
                                @php $reached = $order->orderStatusHistory->pluck('status')->push($order['order_status'])->map(static fn (?string $status): int => (int) array_search($status, array_keys($stops), true))->max(); @endphp
                                <tr>
                                    <td class="k-cell--key"><a class="k-table__key k-num" title="{{ translate('order_details') }}" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">{{ $order->id }}</a></td>
                                    <td class="k-cell--grows">
                                        <span class="k-legs" aria-hidden="true">
                                            @foreach ($stops as $stop => $stopName)<i @class(['is-passed' => $loop->index <= $reached]) data-k-tip="{{ $stopName }}"></i>@endforeach
                                            @foreach ($ends as $end => $endName)@if ($order['order_status'] === $end)<i class="is-gone" data-k-tip="{{ $endName }}"></i>@endif @endforeach
                                        </span>
                                    </td>
                                    <td class="k-cell--state"><x-k.state :status="$order['order_status']">{{ $stops[$order['order_status']] ?? $ends[$order['order_status']] ?? translate($order['order_status']) }}</x-k.state></td>
                                    <td class="k-cell--do">
                                        <button type="button" data-id="{{ $order['id'] }}" class="k-btn k-btn--ghost k-btn--sm order-status-history" data-bs-toggle="modal" data-bs-target="#exampleModalLong">{{ translate('day_by_day') }}</button>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @else
                        <x-k.empty :scene="$asksFor ? 'search_none' : 'van'" :title="$asksFor ? translate('no_order_with_this_number') : translate('they_were_given_no_order_yet')"
                                   :text="$asksFor ? translate('only_orders_this_rider_was_given_are_searched') : translate('a_rider_is_given_an_order_on_the_page_of_the_order')" />
                    @endif
                    @if ($orders->hasPages())
                        <x-slot:pager>
                            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $orders->firstItem() }}–{{ $orders->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $orders->total() }}</span></span>
                            <div>{{ $orders->appends(request()->except('page'))->links() }}</div>
                        </x-slot:pager>
                    @endif
                </x-k.data-view>
            </div>
        </div>
    </div>

    <div class="modal fade k-dialog k-dialog--narrow" id="exampleModalLong" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ translate('order_history') }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content load-with-ajax"></div>
        </div>
    </div>
    <span class="status-history-url" data-url="{{ route('admin.delivery-man.ajax-order-status-history', ['order' => ':id'] ) }}"></span>
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/admin/deliveryman.js')}}"></script>
@endpush
