@extends('layouts.admin.app')

@section('title', translate('shipping_zones'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('shipping_zones')" :subtitle="translate('how_much_a_parcel_costs_by_where_it_goes_and_what_it_weighs')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-zone" aria-controls="new-zone"><x-k.icon name="plus" :size="16" />{{ translate('add_zone') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-far">
            <aside class="k-pane k-night k-far__ask">
                <form action="{{ route('admin.marketplace.shipping-zones.toggle') }}" method="post" class="k-far__switch">
                    @csrf
                    <input type="hidden" name="status" value="{{ $zoneShippingEnabled ? 0 : 1 }}">
                    <span @class(['is-on' => $zoneShippingEnabled])>
                        <b>{{ $zoneShippingEnabled ? translate('the_shop_charges_by_zone') : translate('the_shop_does_not_charge_by_zone') }}</b>
                        <small>{{ $zoneShippingEnabled ? translate('where_no_zone_fits_the_usual_delivery_price_stays') : translate('everyone_pays_the_usual_delivery_price') }}</small>
                    </span>
                    <button class="k-btn {{ $zoneShippingEnabled ? 'k-btn--secondary' : 'k-btn--primary' }}" data-k-sure="{{ translate('change_it_for_all_customers') }}">
                        {{ $zoneShippingEnabled ? translate('turn_off') : translate('turn_on') }}
                    </button>
                </form>

                <form method="get" class="k-far__parcel">
                    <h2>{{ translate('try_a_parcel') }}</h2>
                    <x-k.field :label="translate('goes_to')" for="parcel-country">
                        <input type="text" name="country" id="parcel-country" list="places-of-addresses" value="{{ $preview['input']['country'] ?? '' }}" class="form-control" placeholder="{{ translate('country') }}" autocomplete="off">
                        <datalist id="places-of-addresses">@foreach ($places as $place)<option value="{{ $place }}"></option>@endforeach</datalist>
                    </x-k.field>
                    <x-k.field :label="translate('region')" for="parcel-region"><input type="text" name="region" id="parcel-region" value="{{ $preview['input']['region'] ?? '' }}" class="form-control"></x-k.field>
                    <div class="k-newone__two">
                        <x-k.field :label="translate('weight')" for="parcel-weight"><span class="k-unit"><input type="number" step="0.01" min="0" name="weight" id="parcel-weight" value="{{ $preview['input']['weight'] ?? '' }}" class="form-control" inputmode="decimal"><span class="k-unit__of">{{ lcfirst(translate('kilogram_short')) }}</span></span></x-k.field>
                        <x-k.field :label="translate('order_value')" for="parcel-value"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="0" name="order_value" id="parcel-value" value="{{ $preview['input']['order_value'] ?? '' }}" class="form-control" inputmode="decimal"></x-k.field>
                    </div>
                    <button class="k-btn k-btn--primary">{{ translate('what_does_it_cost') }}</button>
                </form>
                @if ($preview)
                    <div class="k-far__answer" role="status">
                        @if ($preview['result'])
                            <strong>@if ($preview['result']['free']){{ translate('free') }}@else<span class="k-num">{{ amountWithCode(amount: $preview['result']['cost'], currencyCode: getCurrencyCode()) }}</span>@endif</strong>
                            <p>{{ translate('it_falls_into') }}: <b><bdi>{{ $preview['result']['zone']->name }}</bdi></b></p>
                        @else
                            <p>{{ translate('no_zone_matches_this_destination_flat_shipping_would_apply') }}</p>
                        @endif
                    </div>
                @endif
            </aside>

            <section class="k-far__road" aria-label="{{ translate('all_zones') }}">
                @if ($zones->isEmpty())
                    <x-k.empty scene="pin" :title="translate('no_shipping_zones_yet')" :text="translate('until_there_is_one_everyone_pays_the_usual_delivery_price')" />
                @else
                    <p class="k-far__door"><x-k.icon name="store" :size="20" />{{ translate('asked_from_the_top_the_first_zone_that_fits_sets_the_price') }}</p>
                    <ol>@foreach ($zones as $z)@include('admin-views.marketplace.partials.supply._zone')@endforeach</ol>
                    <p @class(['k-far__end', 'is-found' => $preview && ! $preview['result']])>{{ translate('fits_nowhere') }}: {{ translate('the_usual_delivery_price') }}</p>
                @endif
            </section>
        </div>
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-zone" aria-labelledby="new-zone-title" @if ($errors->any()) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-zone-title">{{ translate('add_zone') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.shipping-zones.store') }}" method="post">
            @csrf
            <x-k.field :label="translate('name')" for="zone-name" required :error="$errors->first('name')"><input type="text" name="name" id="zone-name" class="form-control" required maxlength="191" value="{{ old('name') }}"></x-k.field>
            <x-k.field :label="translate('countries')" for="zone-countries" :hint="translate('blank_means_rest_of_world')" :error="$errors->first('countries')">
                <div class="k-places" data-k-writes="zone-countries">
                    @foreach ($places as $market => $place)<button type="button" value="{{ $place }}" aria-pressed="false"><x-k.flag :market="$market" :size="18" />{{ App\Services\Storefront\StorefrontChoice::nameOf(country: $market) }}</button>@endforeach
                </div>
                <input type="text" name="countries" id="zone-countries" class="form-control" value="{{ old('countries') }}" dir="ltr" aria-label="{{ translate('countries_comma_separated') }}">
            </x-k.field>
            <x-k.field :label="translate('only_in_these_regions')" for="zone-regions" :hint="translate('regions_comma_separated')" :error="$errors->first('regions')"><input type="text" name="regions" id="zone-regions" class="form-control" value="{{ old('regions') }}"></x-k.field>
            <div class="k-newone__two">
                <x-k.field :label="translate('a_parcel_costs')" for="zone-base" required :error="$errors->first('base_cost')"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="base_cost" id="zone-base" class="form-control" min="0" value="{{ old('base_cost', 0) }}" required inputmode="decimal"></x-k.field>
                <x-k.field :label="translate('and_for_each_kg')" for="zone-kg" :error="$errors->first('per_kg_cost')"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="per_kg_cost" id="zone-kg" class="form-control" min="0" value="{{ old('per_kg_cost', 0) }}" inputmode="decimal"></x-k.field>
                <x-k.field :label="translate('free_over')" for="zone-free" :hint="translate('empty_means_never')" :error="$errors->first('free_over')"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="free_over" id="zone-free" class="form-control" min="0" value="{{ old('free_over') }}" inputmode="decimal"></x-k.field>
                <x-k.field :label="translate('priority')" for="zone-priority" :hint="translate('the_smallest_is_asked_first')" :error="$errors->first('priority')"><input type="number" name="priority" id="zone-priority" class="form-control" min="0" value="{{ old('priority', 10) }}" inputmode="numeric"></x-k.field>
            </div>
            <button class="k-btn k-btn--primary">{{ translate('add_zone') }}</button>
        </form>
    </div>
@endsection
