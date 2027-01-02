@extends('layouts.admin.app')

@section('title', translate('odoo_trade_units'))

@php $of = ['scope' => $scope->id]; @endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_trade_units')" :subtitle="translate('odoo_trade_units_help')" :back="route('admin.accounting.odoo.trade.index', $of)">
            <x-slot:actions>
                <form method="POST" action="{{ route('admin.accounting.odoo.trade.units.read', $of) }}">
                    @csrf
                    <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('odoo_trade_read_units') }}</button>
                </form>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.accounting.odoo.trade._menu')

        <section class="k-threads">
            <div class="k-threads__heads"><b>{{ translate('odoo_trade_in_the_shop') }}</b><i></i><b>{{ translate('odoo_trade_in_odoo') }}</b></div>
            <ul>
                @foreach ($ours as $unit)
                    <li>
                        <div class="k-threads__ours"><b><bdi>{{ $unit['unit'] }}</bdi></b></div>
                        <div @class(['k-threads__end', 'is-tied' => $unit['remote'] !== null])>
                            <i aria-hidden="true"></i>
                            @if ($unit['remote'] !== null)
                                <div class="k-threads__theirs"><b><bdi>{{ $unit['name'] ?: $unit['remote'] }}</bdi></b></div>
                                <x-k.badge tone="success">{{ translate('odoo_trade_unit_tied') }}</x-k.badge>
                            @elseif ($theirs->isEmpty())
                                <div class="k-threads__theirs"><small>{{ translate('odoo_trade_unit_not_tied') }}</small></div>
                            @else
                                <form class="k-threads__theirs k-row" method="POST" action="{{ route('admin.accounting.odoo.trade.units.tie', $of) }}">
                                    @csrf
                                    <input type="hidden" name="unit" value="{{ $unit['unit'] }}">
                                    <select class="form-control" name="remote" aria-label="{{ translate('odoo_trade_in_odoo') }}: {{ $unit['unit'] }}" required>
                                        <option value="">{{ translate('odoo_trade_choose') }}</option>
                                        @foreach ($theirs as $remote => $name)<option value="{{ $remote }}">{{ $name }}</option>@endforeach
                                    </select>
                                    <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_trade_tie') }}</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
@endsection
