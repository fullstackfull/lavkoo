@extends('layouts.vendor.app')

@section('title', translate('what_they_earned') . ': ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    @php
        $lines = \App\Services\Delivery\RidersOfAShop::linesOf(account: $riderAccount ?? null, rider: $deliveryMan, withdrawable: (float) $withdrawableBalance)
            ->map(static fn (array $line): array => $line + ['stays_until_cash' => max(0, $line['current_balance'] - $line['pending_withdraw'] - $line['withdrawable_balance'])]);
        $money = static fn (array $line, string $figure): string => riderMoney(currencyCode: $line['is_platform_money'] ? null : $line['currency_code'], amount: $line[$figure]);
        $names = ['pending' => translate('pending'), 'confirmed' => translate('confirmed'), 'processing' => translate('packaging'), 'out_for_delivery' => translate('out_for_delivery'), 'delivered' => translate('delivered'), 'failed' => translate('Failed_To_Deliver'), 'returned' => translate('returned'), 'canceled' => translate('canceled')];
    @endphp
    <x-k.area name="team" />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        @include('vendor-views.delivery-man.partials._file')

        <div class="k-payday">
            <section class="k-payday__slip">
                <h2>{{ translate('pay_slip') }}</h2>
                @foreach ($lines as $line)
                    <dl>
                        <div class="is-lead"><dt>{{ translate('total_Earning') }}</dt><dd class="k-num">{{ $money($line, 'total_earn') }}</dd></div>
                        <div><dt>{{ translate('withdrawn') }}</dt><dd class="k-num">{{ $money($line, 'total_withdraw') }}</dd></div>
                        <div><dt>{{ translate('withdrawable_balance') }}</dt><dd class="k-num">{{ $money($line, 'withdrawable_balance') }}</dd></div>
                        @if ($line['pending_withdraw'] > 0)<div><dt>{{ translate('pending_withdraw') }}</dt><dd class="k-num">{{ $money($line, 'pending_withdraw') }}</dd></div>@endif
                        @if ($line['stays_until_cash'] > 0)<div><dt>{{ translate('waits_until_the_cash_is_handed_over') }}</dt><dd class="k-num">{{ $money($line, 'stays_until_cash') }}</dd></div>@endif
                    </dl>
                @endforeach
                <p>{{ translate('a_fee_is_theirs_once_the_order_is_delivered') }}</p>
            </section>

            <section class="k-payday__fees">
                <header>
                    <h2>{{ translate('fee_of_every_order') }}: <span class="k-num">{{ $orders->total() }}</span></h2>
                    <form method="GET" role="search">
                        <div class="k-search"><x-k.icon name="search" :size="15" /><input type="search" name="search" class="k-input" value="{{ $searchValue }}" placeholder="{{ translate('search_by_order_no') }}" aria-label="{{ translate('search_by_order_no') }}"></div>
                    </form>
                </header>
                @if (count($orders) > 0)
                    <ol id="set-rows" data-k-rows>
                        @foreach($orders as $order)
                            <li @class(['is-theirs' => $order['order_status'] === 'delivered'])>
                                <a class="k-num" href="{{route('vendor.orders.details',$order['id'])}}" aria-label="{{ translate('order_no') }} {{ $order['id'] }}">{{$order['id']}}</a>
                                <x-k.state :status="$order['order_status']">{{ $names[$order['order_status']] ?? translate($order['order_status']) }}</x-k.state>
                                <b class="k-num">{{ orderMoney(order: $order, amount: $order->deliveryman_charge) }}</b>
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
                    <x-k.empty :scene="$searchValue ? 'search_none' : 'receipt'" :title="$searchValue ? translate('no_order_with_this_number') : translate('they_were_given_no_order_yet')"
                               :text="$searchValue ? translate('only_orders_this_rider_was_given_are_searched') : translate('a_rider_is_given_an_order_on_the_page_of_the_order')" />
                @endif
            </section>
        </div>
    </div>
@endsection
