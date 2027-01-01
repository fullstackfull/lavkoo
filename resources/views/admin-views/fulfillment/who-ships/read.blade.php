@extends('layouts.admin.app')

@section('title', translate('read_it_before_saving'))

@section('content')
    <x-k.area name="dispatch" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('read_it_before_saving')" :subtitle="$said['title']" :back="route('admin.fulfillment-providers.who-ships.rules')" :back-label="translate('rules_of_shipping')" />

        <section class="k-pane k-night k-stage k-oath">
            <h2>{{ $said['title'] }}</h2>
            @include('admin-views.fulfillment.who-ships._words', ['words' => $words])
            <footer>
                <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.rules.put', $id) }}">@csrf<input type="hidden" name="rule" value="{{ json_encode($said) }}"><x-k.button variant="primary" type="submit">{{ translate('put_it_into_the_draft') }}</x-k.button></form>
                <x-k.button variant="secondary" data-k-go-back :href="route('admin.fulfillment-providers.who-ships.rules.edit', $id)">{{ translate('change_something') }}</x-k.button>
                <p>{{ translate('a_draft_ships_nothing') }}</p>
            </footer>
        </section>

        <section class="k-pane k-seen" aria-labelledby="k-seen-name">
            <h2 class="k-title" id="k-seen-name">{{ translate('what_it_would_change') }}</h2>
            <p class="k-note">{{ translate('made_up_parcels_and_no_customers') }}</p>
            @include('admin-views.fulfillment.who-ships._effect')
        </section>
    </div>
@endsection
