@extends('layouts.admin.app')

@section('title', $seller?->shop->name ?? translate("shop_name_not_found"))

@section('content')
    @php
        use App\Utils\OrderManager;

        $stands = requestString('order_status');
        $asked = array_filter(['order_status' => $stands, 'searchValue' => requestString('searchValue')]);
        $part = fn (?string $status): string => route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'order'] + array_filter(['order_status' => $status, 'searchValue' => requestString('searchValue')]));
        $stop = fn (string $key, string $label, string $counted): array => ['key' => $key, 'label' => $label, 'count' => $allOrdersInfo[$counted], 'href' => $part($key)];
        $stops = [
            $stop('pending', translate('Pending'), 'pending_order'),
            $stop('confirmed', translate('Confirmed'), 'confirmed_order'),
            $stop('processing', translate('Packaging'), 'processing_order'),
            $stop('out_for_delivery', translate('Out_for_Delivery'), 'out_for_delivery_order'),
            $stop('delivered', translate('Delivered'), 'delivered_order'),
        ];
        $exits = [
            $stop('canceled', translate('Canceled'), 'canceled_order') + ['after' => 0],
            $stop('failed', translate('Failed_to_Deliver'), 'failed_order') + ['after' => 3],
            $stop('returned', translate('Returned'), 'returned_order') + ['after' => 4],
        ];
        $names = array_column([...$stops, ...$exits], 'label', 'key');
    @endphp
    <x-k.area name="orders" />
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        @include('admin-views.vendor.partials._shopline', ['part' => 'order'])

        <x-k.journey :all="['label' => translate('all'), 'count' => array_sum($allOrdersInfo), 'href' => $part(null)]"
                     :at="$stands !== '' ? $stands : 'all'" :steps="$stops" :exits="$exits" aria-label="{{ translate('where_the_orders_are') }}" />

        <x-k.data-view :order="$sorting" :names="['number' => translate('date'), 'amount' => translate('Total_Amount')]" searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_orders')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download" :href="route('admin.vendors.order-list-export',[$seller['id']] + $asked + $sorting->inTheAddress())">{{ translate('export') }}</x-k.button>
            </x-slot:actions>

            @if(count($orders)==0)
                <x-k.empty :scene="$asked ? 'search_none' : 'bag_empty'" :title="translate($asked ? 'no_order_found' : 'no_orders_yet')" :text="translate($asked ? 'no_order_of_this_shop_fits' : 'its_first_order_appears_here')">
                    <x-slot:action>@if ($asked) <x-k.button variant="secondary" :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'order'])">{{ translate('clear_all') }}</x-k.button> @endif</x-slot:action>
                </x-k.empty>
            @else
                <table class="k-table k-table--folds k-sold">
                    <thead>
                    <tr>
                        <x-k.sort :order="$sorting" by="number">{{ translate('order') }}</x-k.sort>
                        <th class="k-cell--grows">{{ translate('customer') }}</th>
                        <th>{{ translate('order_Status') }}</th>
                        <x-k.sort :order="$sorting" by="amount" class="k-table__num">{{translate('Total_Amount')}}</x-k.sort>
                        <th class="k-cell--do"><span class="visually-hidden">{{ translate('action') }}</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($orders as $order)
                        @php $summary = OrderManager::getOrderTotalPriceSummary(order: $order); @endphp
                        @include('admin-views.vendor.partials._sold', ['money' => orderMoney(order: $order, amount: $summary['totalAmount'])])
                    @endforeach
                    </tbody>
                </table>
            @endif

            @if ($orders->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }} <span class="k-num">{{ $orders->firstItem() }}–{{ $orders->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $orders->total() }}</span>
                    </span>
                    <div>{!! $orders->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @if($orders->isNotEmpty())
        @foreach($orders as $order)
            @if($order->edited_status == 1 && $order?->edit_return_amount > 0)
                @include('admin-views.order.partials.modal.order-edit-return-amount-modal',['order' => $order])
            @endif
        @endforeach
    @endif
@endsection
