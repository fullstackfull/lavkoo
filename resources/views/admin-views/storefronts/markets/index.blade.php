@extends('layouts.admin.app')


@section('title', translate('register_of_markets'))

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('register_of_markets')" :subtitle="translate('a_market_is_added_here_as_a_draft_and_sells_only_when_everything_it_needs_is_on_record_and_a_person_activates_it')">
            <x-slot:actions>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.storefronts.index') }}">{{ translate('storefronts') }}</a>
                @if ($mayAddAMarket)
                    <a class="btn btn-primary btn-sm" href="{{ route('admin.storefronts.markets.create') }}">{{ translate('add_a_market') }}</a>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @unless ($registerIsOn)
            <div class="alert alert-info fs-12" role="note" data-register="off">{{ translate('the_register_of_markets_is_switched_off_so_the_markets_are_the_ones_of_the_configuration') }}</div>
        @endunless
        @include('admin-views.storefronts.markets.partials._errors')

        <x-k.card :padded="false">
            <div class="k-table-wrap table-responsive">
                <table class="k-table">
                    <thead><tr>
                        <th>{{ translate('market') }}</th>
                        <th>{{ translate('country') }}</th>
                        <th>{{ translate('currency') }}</th>
                        <th>{{ translate('time_zone') }}</th>
                        <th>{{ translate('status') }}</th>
                        <th>{{ translate('still_missing') }}</th>
                        <th></th>
                    </tr></thead>
                    <tbody>
                    @foreach ($markets as $market)
                        <tr data-market="{{ $market['code'] }}" data-state="{{ $market['is_retired'] ? 'retired' : $market['state'] }}">
                            <td>
                                <strong>{{ $market['market']['name'] ?? $market['code'] }}</strong>
                                <span class="text-muted fs-12" dir="ltr">{{ $market['code'] }}</span>
                                @if ($market['is_landing'])<x-k.badge tone="accent" :dot="false">{{ translate('served_first') }}</x-k.badge>@endif
                            </td>
                            <td dir="ltr" class="text-start">{{ $market['market']['country'] ?? $market['code'] }}</td>
                            <td dir="ltr" class="text-start">{{ $market['market']['currency'] ?? '' }}</td>
                            <td dir="ltr" class="text-start">{{ $market['market']['timezone'] ?? '' }}</td>
                            <td>@include('admin-views.storefronts.markets.partials._state', ['market' => $market])</td>
                            <td>
                                @if ($market['unmet'] === [])
                                    <x-k.badge tone="success" :dot="false">{{ translate('nothing') }}</x-k.badge>
                                @else
                                    <span class="k-num">{{ count($market['unmet']) }}</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.storefronts.markets.setup', $market['code']) }}">{{ translate('setup_of_the_market') }}</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-k.card>
    </div>
@endsection
