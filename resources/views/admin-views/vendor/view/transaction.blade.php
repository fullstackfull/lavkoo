@extends('layouts.admin.app')

@section('title', $seller?->shop->name ?? translate("shop_name_not_found"))

@section('content')
    @php
        $asked = array_filter(request()->only(['status', 'customer_id', 'date_type', 'searchValue']), fn ($value): bool => $value !== null && $value !== 'all' && $value !== '0');
        $here = route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'transaction']);
    @endphp
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        @include('admin-views.vendor.partials._shopline', ['part' => 'transaction'])

        <form action="{{ url()->current() }}" method="GET" class="k-book-ask" data-k-book-ask>
            @if (requestString('searchValue'))<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
            <x-k.field :label="translate('customer')" for="customer_id">
                <select class="custom-select" name="customer_id" id="customer_id" data-choices="customers">
                    @foreach($customers as $customer)
                        <option value="{{ $customer['id'] }}" {{ (request('customer_id', 'all') === (string) $customer['id']) ? 'selected' : '' }}>{{ $customer['text'] }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('status')" for="status">
                <select class="k-select" name="status" id="status">
                    <option value="all" {{ request('status') == 'all'? 'selected' : '' }}>{{translate('all')}}</option>
                    <option value="disburse" {{ request('status') == 'disburse'? 'selected' : '' }}>{{ translate('settled_with_the_shop') }}</option>
                    <option value="hold" {{ request('status') == 'hold'? 'selected' : '' }}>{{ translate('still_held') }}</option>
                </select>
            </x-k.field>
            <x-k.field :label="translate('date')" for="date_type">
                <select class="k-select" name="date_type" id="date_type">
                    <option value="">{{ translate('any_time') }}</option>
                    @foreach (['this_year' => 'this_Year', 'this_month' => 'this_Month', 'this_week' => 'this_Week', 'today' => 'today', 'custom_date' => 'custom_Date'] as $type => $words)
                        <option value="{{ $type }}" @selected($period?->type === $type)>{{ translate($words) }}</option>
                    @endforeach
                </select>
            </x-k.field>
            <div class="k-book-ask__days" data-k-days @if ($period?->type !== 'custom_date') hidden @endif>
                <label class="k-day" id="from_div"><span>{{ translate('from') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from" id="from_date" value="{{ $period?->type === 'custom_date' ? $period->from->toDateString() : '' }}" aria-label="{{ translate('Start_Date') }}" @required($period?->type === 'custom_date') @disabled($period?->type !== 'custom_date')></label>
                <label class="k-day" id="to_div"><span>{{ translate('to') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to" id="to_date" value="{{ $period?->type === 'custom_date' ? $period->to->toDateString() : '' }}" aria-label="{{ translate('End_Date') }}" @required($period?->type === 'custom_date') @disabled($period?->type !== 'custom_date')></label>
            </div>
            <x-k.button variant="primary" type="submit">{{ translate('filter') }}</x-k.button>
            @if ($asked)<x-k.button variant="ghost" :href="$here">{{ translate('clear_all') }}</x-k.button>@endif
        </form>

        @if ($sums->isNotEmpty())
            @include('admin-views.vendor.partials._book')
        @endif

        <x-k.data-view :order="$sorting" :names="['number' => translate('date'), 'amount' => translate('order_amount'), 'kept' => translate('to_the_shop')]" :title="translate('sale_by_sale')" :count="$transactions->total()" searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('order_or_transaction_number')">
            @if(count($transactions)==0)
                <x-k.empty :scene="$asked ? 'search_none' : 'receipt'" :title="translate($asked ? 'no_data_found' : 'its_book_is_still_empty')" :text="translate($asked ? 'no_sale_of_this_shop_fits' : 'every_sale_is_written_here')">
                    <x-slot:action>@if ($asked) <x-k.button variant="secondary" :href="$here">{{ translate('clear_all') }}</x-k.button> @endif</x-slot:action>
                </x-k.empty>
            @else
                <table class="k-table k-table--folds k-sales">
                    <thead>
                    <tr>
                        <x-k.sort :order="$sorting" by="number">{{ translate('order') }}</x-k.sort>
                        <th class="k-cell--grows">{{translate('customer_name')}}</th>
                        <th>{{ translate('paid_by') }}</th>
                        <x-k.sort :order="$sorting" by="amount" class="k-table__num">{{translate('order_amount')}}</x-k.sort>
                        <x-k.sort :order="$sorting" by="kept" class="k-table__num">{{ translate('to_the_shop') }}</x-k.sort>
                        <th>{{ translate('taken_from_it') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($transactions as $transaction)
                        @php $received = $transaction->getRawOriginal('received_by'); @endphp
                        <tr>
                            <td class="k-cell--key">
                                <a class="k-table__key k-num" href="{{ route('admin.vendors.order-details', ['order_id' => $transaction['order_id'], 'vendor_id' => $seller['id']]) }}">{{$transaction['order_id']}}</a>
                                <span class="k-table__under">
                                    <time datetime="{{ $transaction['created_at'] }}">{{ dateForItsReaders($transaction['created_at'], 'j M Y') }}</time>
                                    <span class="k-sales__id" title="{{ translate('transaction_id') }}"><bdi class="k-num">{{$transaction['transaction_id']}}</bdi></span>
                                </span>
                            </td>
                            <td class="k-cell--grows"><span dir="auto">{{ $transaction->order?->is_guest ? translate('guest_customer'):($transaction->order?->customer ? nameForItsReaders($transaction->order->customer->f_name.' '.$transaction->order->customer->l_name) : translate('Customer_not_found!')) }}</span></td>
                            <td class="k-sales__way"><div>{{translateIfKnown(str_replace('_',' ',$transaction['payment_method']))}}
                                <span class="k-table__under">
                                    @if ($received)<span>{{ translate('received_by') }}: {{ translate($received === 'seller' ? 'the_shop' : ($received === 'admin' ? 'the_platform' : $received)) }}</span>@endif
                                    @if ($transaction['delivered_by'])<span>{{ translate('delivered_by') }}: {{ translate($transaction['delivered_by'] === 'seller' ? 'the_shop' : ($transaction['delivered_by'] === 'admin' ? 'the_platform' : $transaction['delivered_by'])) }}</span>@endif
                                </span></div>
                            </td>
                            <td class="k-table__num"><span class="k-num">{{orderMoney(order: $transaction, amount: $transaction['order_amount'])}}</span></td>
                            <td class="k-table__num"><div><b class="k-num">{{orderMoney(order: $transaction, amount: $transaction['seller_amount'])}}</b>
                                <small @class(['k-sales__state', 'is-held' => $transaction['status'] != 'disburse'])>{{ translate($transaction['status'] == 'disburse' ? 'settled_with_the_shop' : 'still_held') }}</small></div></td>
                            <td class="k-cell--taken">
                                <dl>
                                    <div><dt>{{translate('commission')}}</dt><dd class="k-num">{{orderMoney(order: $transaction, amount: $transaction['admin_commission'])}}</dd></div>
                                    <div><dt>{{translate('delivery_charge')}}</dt><dd class="k-num">{{orderMoney(order: $transaction, amount: $transaction['delivery_charge'])}}</dd></div>
                                    <div><dt>{{translate('tax')}}</dt><dd class="k-num">{{orderMoney(order: $transaction, amount: $transaction['tax'])}}</dd></div>
                                </dl>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            @if ($transactions->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }} <span class="k-num">{{ $transactions->firstItem() }}–{{ $transactions->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $transactions->total() }}</span>
                    </span>
                    <div>{!! $transactions->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
