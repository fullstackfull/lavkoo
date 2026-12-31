@extends('layouts.admin.app')

@section('title', translate('cash_that_couriers_owe'))

@section('content')
    <x-k.area name="orders" script />
    <div class="content container-fluid k-courier-cash">
        <x-k.page-header :title="translate('cash_that_couriers_owe')" :subtitle="translate('what_couriers_took_at_the_doors_and_have_not_paid_to_the_shop_yet')">
            <x-slot:actions>
                <form class="k-courier-cash__since" method="POST" action="{{ route('admin.orders.courier-cash.count-from') }}">
                    @csrf
                    <label for="k-cash-since">{{ translate('orders_placed_since') }}</label>
                    <input class="form-control" type="date" id="k-cash-since" name="since" value="{{ $since?->toDateString() }}" max="{{ now()->toDateString() }}">
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('apply') }}</button>
                </form>
            </x-slot:actions>
        </x-k.page-header>

        @if ($couriers === [])
            <x-k.empty scene="parcel" :title="translate('no_courier_has_taken_cash_yet')" :text="translate('a_courier_comes_here_with_the_first_cash_order_it_carries')" />
        @else
            <ul class="k-courier-cash__couriers">
                @foreach ($couriers as $courier)
                    <li>
                        <a href="{{ route('admin.orders.courier-cash.courier', ['courier' => $courier['key']]) }}">
                            <h2><bdi>{{ $courier['name'] }}</bdi></h2>
                            @forelse ($courier['owed'] as $currency => $owed)
                                <p class="k-courier-cash__owed k-num" dir="ltr">{{ amountWithCode($owed['owed']->toFloat(), $currency) }}</p>
                                <p class="k-muted">
                                    @if ($owed['missing'] > 0)<span>{{ translate('orders_on_no_sheet') }}: <b class="k-num">{{ number_format($owed['missing']) }}</b></span>@endif
                                    @if ($owed['short'] > 0)<span>{{ translate('orders_paid_in_part') }}: <b class="k-num">{{ number_format($owed['short']) }}</b></span>@endif
                                </p>
                            @empty
                                <p class="k-courier-cash__clear"><x-k.icon name="check" :size="18" />{{ translate('it_owes_nothing') }}</p>
                            @endforelse
                            <span class="k-courier-cash__go"><x-k.icon name="chevron-end" :size="18" :directional="true" /></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
