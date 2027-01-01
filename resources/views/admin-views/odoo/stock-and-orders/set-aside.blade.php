@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\Odoo\StockAndOrders\ReasonWords')
@use('App\Models\OdooSetAside')
@use('App\Services\Odoo\StockAndOrders\Panel\SetAsideDesk')

@section('title', translate('set_aside'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('set_aside')" :subtitle="translate('set_aside_help')" />
        @include('admin-views.odoo.stock-and-orders._ways')

        <x-k.data-view :title="translate('set_aside')" :count="$rows->total()" :searchable="false">
            <x-slot:tabs>
                @foreach ([OdooSetAside::OPEN => 'waiting_for_a_decision', OdooSetAside::LEFT => 'left_as_it_is', OdooSetAside::TAKEN => 'made_an_order'] as $one => $word)
                    <a class="k-tab" href="{{ route('admin.odoo.stock-and-orders.aside', ['state' => $one]) }}" role="tab" aria-selected="{{ $state === $one ? 'true' : 'false' }}">{{ translate($word) }}</a>
                @endforeach
            </x-slot:tabs>
            @if ($rows->isEmpty())
                <x-k.empty scene="rings" :title="translate('nothing_was_set_aside')" :text="translate('nothing_was_set_aside_help')" />
            @else
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('number') }}</th><th>{{ translate('reason') }}</th><th class="k-table__num">{{ translate('here') }}</th><th class="k-table__num">{{ translate('in_odoo') }}</th><th>{{ translate('since') }}</th><th><span class="visually-hidden">{{ translate('action') }}</span></th></tr></thead>
                    <tbody>
                    @foreach ($rows as $row)
                        @php
                            $facts = $row->facts ?? [];
                            $orderId = $facts['order'] ?? (str_starts_with($row->subject, 'order:') ? substr($row->subject, 6) : null);
                        @endphp
                        <tr>
                            <td class="k-cell--key">@if ($orderId)<a href="{{ route('admin.orders.details', ['id' => $orderId]) }}"><bdi>{{ $facts['number'] ?? $orderId }}</bdi></a>@else<bdi>{{ $facts['number'] ?? $row->subject }}</bdi>@endif<span class="k-table__under">{{ $scopes[$row->scope_id] ?? '' }}</span></td>
                            <td>{{ ReasonWords::of($row->reason) }}@foreach ($facts['references'] ?? [] as $reference)<span class="k-table__under"><bdi>{{ $reference }}</bdi></span>@endforeach</td>
                            <td class="k-table__num k-num">@isset($facts['here'])<bdi>{{ $facts['here'] }} {{ $facts['currency'] ?? '' }}</bdi>@else — @endisset</td>
                            <td class="k-table__num k-num">@isset($facts['there'])<bdi>{{ $facts['there'] }} {{ $facts['currency_there'] ?? '' }}</bdi>@else — @endisset</td>
                            <td>{{ dateForItsReaders($row->created_at, 'j M Y, H:i') }}</td>
                            <td>@if ($row->state === OdooSetAside::OPEN)<div class="k-row">
                                @if (SetAsideDesk::mayBecomeAnOrder($row))
                                    <form method="POST" action="{{ route('admin.odoo.stock-and-orders.aside.order', $row->id) }}">@csrf<button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('make_an_order_of_it') }}</button></form>
                                @endif
                                <form method="POST" action="{{ route('admin.odoo.stock-and-orders.aside.leave', $row->id) }}">@csrf<button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('leave_it_as_it_is') }}</button></form>
                            </div>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            @if ($rows->hasPages())<x-slot:pager>{{ $rows->links() }}</x-slot:pager> @endif
        </x-k.data-view>
    </div>
@endsection
