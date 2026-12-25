@extends('layouts.admin.app')

@section('title', translate('add_a_market'))

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_a_market')" :subtitle="translate('it_begins_as_a_draft_nobody_can_reach_and_nothing_is_sold_there_until_it_is_activated')">
            <x-slot:actions>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.storefronts.markets.index') }}">{{ translate('back') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.storefronts.markets.partials._errors')

        <form method="POST" action="{{ route('admin.storefronts.markets.store') }}">@csrf
            <x-k.card :title="'1 · ' . translate('market_step_identity')" class="mb-3">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <x-k.field :label="translate('country')" name="country" required :hint="translate('a_country_that_has_a_shop_already_gets_a_second_one_with_the_currency_the_telephone_and_the_addresses_of_the_first')">
                            <select class="form-select" id="country" name="country" required>
                                <option value=""></option>
                                @foreach ($countries as $code => $name)
                                    <option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }} ({{ $code }}){{ in_array($code, $served, true) ? ' · ' . translate('a_second_shop') : '' }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    </div>
                </div>
                @include('admin-views.storefronts.markets.partials._identity-fields', ['market' => []])
            </x-k.card>
            <x-k.card :title="'2 · ' . translate('market_step_money')" class="mb-3">
                @include('admin-views.storefronts.markets.partials._money-fields', ['market' => []])
            </x-k.card>
            <x-k.card :title="'3 · ' . translate('market_step_language_and_places')" class="mb-3">
                @include('admin-views.storefronts.markets.partials._places-fields', ['market' => []])
            </x-k.card>
            <button class="btn btn-primary" type="submit">{{ translate('add_the_market_as_a_draft') }}</button>
        </form>
    </div>
@endsection
