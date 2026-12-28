@extends('layouts.seller.app')

@section('title', translate('foundation'))

@php
    /* The parts of the centre on one sheet, for whoever builds with them. It opens only where faults are shown, and never in a shop. */
    $lamps = ['good' => 'all_is_well', 'medium' => 'medium', 'high' => 'high', 'critical' => 'critical'];
    $bottles = [0 => 'out_of_stock', 14 => 'running_low', 62 => 'reserved', 100 => 'on_the_shelf'];
    $dues = [now()->addDays(2), now()->addHours(3), now()->subMinutes(40)];
@endphp

@section('content')
    <div class="k-sheet-of-parts">
        <x-k.page-header :title="translate('foundation')" :subtitle="translate('the_parts_the_pages_of_the_centre_are_made_of')">
            <x-slot:actions>
                @foreach (['normal' => 'the_parts', 'empty' => 'when_it_is_empty', 'no_results' => 'when_nothing_is_found'] as $one => $name)<a class="k-quick" href="{{ route('seller.foundation', ['state' => $one]) }}" @if ($state === $one) aria-current="true" @endif>{{ translate($name) }}</a>@endforeach
            </x-slot:actions>
        </x-k.page-header>

        @if ($state === 'empty')
            <x-k.empty scene="bag_empty" :title="translate('no_orders_yet')" :text="translate('orders_appear_here_as_soon_as_customers_buy')" />
        @elseif ($state === 'no_results')
            <x-k.empty scene="search_none" :title="translate('no_orders_match_these_filters')" :text="translate('adjust_or_clear_the_filters_to_see_more')" />
        @else
            <section>
                <h2>{{ translate('system_health') }}</h2>
                <div class="k-lights">@foreach ($lamps as $lamp => $name)<span class="k-light is-{{ $lamp }}"><span class="k-light__glass"><x-k.icon name="orders" :size="20" /></span><b>{{ translate($name) }}</b></span>@endforeach</div>
            </section>
            <section>
                <h2>{{ translate('due') }}</h2>
                <div class="k-sheet-of-parts__row">@foreach ($dues as $due)@include('seller-views.partials._due', ['at' => $due])@endforeach</div>
            </section>
            <section>
                <h2>{{ translate('nav_inventory') }}</h2>
                <div class="k-sheet-of-parts__row">@foreach ($bottles as $full => $name)<span class="k-sheet-of-parts__one"><i @class(['k-flask is-large', 'is-low' => $full < 20]) style="--k-full:{{ $full }}" aria-hidden="true"></i>{{ translate($name) }}</span>@endforeach</div>
            </section>
        @endif
    </div>
@endsection
