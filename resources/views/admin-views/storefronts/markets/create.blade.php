@extends('layouts.admin.app')

@section('title', translate('add_a_market'))

@section('content')
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_a_market')" :subtitle="translate('it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated')" :back="route('admin.storefronts.markets.index')" :backLabel="translate('register_of_markets')" />

        @include('admin-views.storefronts.markets.partials._errors')

        <form method="POST" action="{{ route('admin.storefronts.markets.store') }}">@csrf
            <x-k.bench>
                <x-k.part :title="translate('market_step_identity')">
                    <x-k.field :label="translate('country')" name="country" required :hint="translate('a_country_that_has_a_shop_already_gets_a_second_one_with_the_currency_the_telephone_and_the_addresses_of_the_first')">
                        <select class="form-select" id="country" name="country" required>
                            <option value=""></option>
                            @foreach ($countries as $code => $name)
                                <option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}{{ in_array($code, $served, true) ? ' (' . translate('a_second_shop') . ')' : '' }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    @include('admin-views.storefronts.markets.partials._identity-fields', ['market' => []])
                </x-k.part>
                <x-k.part :title="translate('market_step_money')">
                    @include('admin-views.storefronts.markets.partials._money-fields', ['market' => []])
                </x-k.part>
                <x-k.part :title="translate('market_step_language_and_places')">
                    @include('admin-views.storefronts.markets.partials._places-fields', ['market' => []])
                </x-k.part>
                <x-slot:side>
                    <x-k.look class="k-newdoor" :title="translate('the_new_market')" :note="translate('it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated')">
                        @include('admin-views.storefronts.markets.partials._sign', ['market' => []])
                        <span class="k-gate is-ready"><span class="k-gate__arch" aria-hidden="true"><i></i><i></i></span></span>
                        <dl class="k-facts k-facts--lines">
                            <div><dt>{{ translate('country') }}</dt><dd data-k-mirror="country" data-k-empty="…"></dd></div>
                            <div><dt>{{ translate('currency') }}</dt><dd class="k-num" dir="ltr" data-k-mirror="currency" data-k-empty="…"></dd></div>
                            <div><dt>{{ translate('time_zone') }}</dt><dd dir="ltr" data-k-mirror="timezone" data-k-empty="…"></dd></div>
                            <div><dt>{{ translate('dialling_code') }}</dt><dd class="k-num" dir="ltr" data-k-mirror="dialling_code" data-k-empty="…"></dd></div>
                        </dl>
                    </x-k.look>
                </x-slot:side>
            </x-k.bench>
            <x-k.save making><x-k.button type="submit" variant="primary">{{ translate('add_the_market_as_a_draft') }}</x-k.button></x-k.save>
        </form>
    </div>
@endsection
