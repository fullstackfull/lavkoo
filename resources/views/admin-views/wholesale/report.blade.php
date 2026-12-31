@extends('layouts.admin.app')

@section('title', translate('what_the_groups_bought'))

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="wholesale" />
    <div class="content container-fluid k-trade">
        <x-k.page-header :title="translate('what_the_groups_bought')" :subtitle="translate('and_what_the_same_goods_come_to_at_the_prices_of_everybody')" />
        @include('admin-views.wholesale._head', ['at' => 'report'])

        <form method="get" id="form-data">@include('admin-views.report.partials._period', ['date_type' => $type, 'from' => requestString('from'), 'to' => requestString('to')])</form>

        @forelse ($sold as $money)
            <section class="k-pane k-night k-stage k-trade__sold" aria-label="{{ orderCurrencyCode(order: $money) }}">
                <x-k.totals class="k-trade__totals" :items="[
                    ['label' => translate('paid_by_the_groups'), 'value' => orderMoney(order: $money, amount: $money['paid'])],
                    ['label' => translate('at_the_prices_of_everybody'), 'value' => orderMoney(order: $money, amount: $money['at_public_prices'])],
                    ['label' => translate('less_than_everybody_pays'), 'value' => orderMoney(order: $money, amount: $money['less'])],
                    ['label' => translate('pieces'), 'value' => number_format($money['units'])],
                ]" />
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('group') }}</th><th class="k-table__num">{{ translate('orders') }}</th><th class="k-table__num">{{ translate('pieces') }}</th><th class="k-table__num">{{ translate('paid_by_the_groups') }}</th><th class="k-table__num">{{ translate('at_the_prices_of_everybody') }}</th><th class="k-table__num">{{ translate('less_than_everybody_pays') }}</th></tr></thead>
                    <tbody>
                        @foreach ($money['groups'] as $row)
                            <tr>
                                <td><b dir="auto">{{ $row['name'] }}</b><span class="k-trade__measure" aria-hidden="true"><i style="--k-part: {{ $row['at_public_prices'] > 0 ? round($row['paid'] / $row['at_public_prices'] * 100, 1) : 0 }}%"></i></span></td>
                                <td class="k-table__num" data-k-called="{{ translate('orders') }}"><span class="k-num">{{ number_format($row['orders']) }}</span></td>
                                <td class="k-table__num" data-k-called="{{ translate('pieces') }}"><span class="k-num">{{ number_format($row['units']) }}</span></td>
                                <td class="k-table__num" data-k-called="{{ translate('paid_by_the_groups') }}"><span class="k-num">{{ orderMoney(order: $money, amount: $row['paid']) }}</span></td>
                                <td class="k-table__num" data-k-called="{{ translate('at_the_prices_of_everybody') }}"><span class="k-num">{{ orderMoney(order: $money, amount: $row['at_public_prices']) }}</span></td>
                                <td class="k-table__num" data-k-called="{{ translate('less_than_everybody_pays') }}"><span class="k-num">{{ orderMoney(order: $money, amount: $row['less']) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @empty
            <x-k.pane><x-k.empty icon="chart" :title="translate('no_group_bought_anything_in_this_time')" :text="translate('goods_that_were_sold_at_the_price_of_a_group_stand_here')" /></x-k.pane>
        @endforelse
        <p class="k-note">{{ translate('orders_that_were_cancelled_or_came_back_whole_are_not_counted') }}</p>
    </div>
@endsection
