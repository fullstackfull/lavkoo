@extends('layouts.admin.app')

@section('title', translate('reconciliation'))

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('financial_reconciliation')" :subtitle="translate('worked_out_now_and_nothing_is_written')" />

        @if ($cases !== null)
            @include('admin-views.marketplace.partials._payment-cases')
        @endif

        <div class="k-books">
            <header class="k-books__head">
                <span>{{ translate('what_it_should_be') }}</span>
                <x-k.scene :name="$clean ? 'rings_link' : 'rings_apart'" height="96" />
                <span>{{ translate('what_the_books_say') }}</span>
                <h2>{{ $clean ? translate('the_two_columns_say_the_same') : translate('the_two_columns_do_not_say_the_same') }}</h2>
            </header>

            @foreach ($pairs as $pair)
                <section class="k-pair {{ $pair['differences'] === [] ? 'is-one' : 'is-two' }}">
                    <h3><span>{{ translateIfKnown($pair['sides'][0]) }}</span></h3>
                    <div class="k-pair__knot">
                        <svg viewBox="0 0 64 34" width="64" height="34" aria-hidden="true"><circle cx="{{ $pair['differences'] === [] ? 25 : 16 }}" cy="17" r="13" /><circle cx="{{ $pair['differences'] === [] ? 39 : 48 }}" cy="17" r="13" /></svg>
                        <b>{{ $pair['differences'] === [] ? translate('all_reconciled') : translate('discrepancies_found') }}</b>
                        <small>{{ translate('looked_at') }} <span class="k-num">{{ $pair['checked'] }}</span></small>
                    </div>
                    <h3><span>{{ translateIfKnown($pair['sides'][1]) }}</span></h3>
                    @foreach ($seesEveryCountry ? $pair['differences'] : [] as $find)
                        @php
                            $written = fn ($figure): string => $find['currency'] ? amountWithCode($figure, $find['currency']) : (string) $figure;
                        @endphp
                        <div class="k-pair__find">
                            @if ($find['whose'])
                                <p class="k-pair__whose">
                                    @if ($find['address'])<a href="{{ $find['address'] }}"><bdi>{{ $find['whose'] }}</bdi></a>@else<bdi>{{ $find['whose'] }}</bdi>@endif
                                    @if ($find['counts_entries'])<small>{{ translate('number_of_entries') }}</small>@endif
                                    @if ($find['company'])<small>{{ translate('company') }} <span class="k-num">{{ $find['company'] }}</span></small>@endif
                                </p>
                            @endif
                            <b class="k-num"><small>{{ translate('expected') }}</small>{{ $written($find['expected']) }}</b>
                            <span class="k-pair__gap"><small>{{ translate('between_them') }}</small><span class="k-num">{{ $find['delta'] > 0 ? '+' : '' }}{{ $written($find['delta']) }}</span></span>
                            <b class="k-num"><small>{{ translate('actual') }}</small>{{ $written($find['actual']) }}</b>
                        </div>
                    @endforeach
                </section>
            @endforeach
        </div>

        @include('admin-views.marketplace.partials._checks-of-the-money')
        @if ($seesEveryCountry)
            @include('admin-views.marketplace.partials._gateway-statement')
        @endif
    </div>
@endsection
