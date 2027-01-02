@extends('layouts.admin.app')

@use('App\Services\Markets\Drafts\MarketDrafts')

@section('title', translate('drafts_of_new_markets'))

@section('content')
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('drafts_of_new_markets')" :subtitle="translate('see_what_would_be_added_and_what_stays_before_anything_is_written_and_no_market_is_opened_here')" :back="route('admin.storefronts.markets.index')" :backLabel="translate('register_of_markets')">
            <x-slot:actions>
                @if ($registerIsOn && $somethingWouldChange)
                    <form method="POST" action="{{ route('admin.storefronts.markets.drafts.lay') }}" data-move="lay-the-drafts">@csrf
                        <x-k.button type="submit" variant="primary" icon="plus">{{ translate('lay_the_drafts') }}</x-k.button>
                    </form>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @unless ($registerIsOn)
            <x-k.word tone="warning"><p role="note" data-register="off">{{ translate('the_register_of_markets_is_switched_off_so_nothing_can_be_laid_until_selling_in_several_countries_is_turned_on') }}</p></x-k.word>
        @endunless
        @unless ($somethingWouldChange)
            <x-k.word tone="good"><p role="note" data-nothing-to-lay>{{ translate('everything_the_drafts_hold_is_there_already_and_laying_them_again_changes_nothing') }}</p></x-k.word>
        @endunless
        @include('admin-views.storefronts.markets.partials._errors')

        <div class="k-plots">
        @foreach ($plan as $market)
            <article class="k-plot" data-draft="{{ $market['code'] }}" data-what="{{ $market['what'] }}">
                <header class="k-plot__sign">
                    <x-k.flag :market="$market['code']" :size="44" />
                    <h2>{{ $market['name'] }}</h2>
                    <x-k.badge :tone="match ($market['what']) { MarketDrafts::ADDED => 'success', MarketDrafts::COMPLETED => 'info', default => 'neutral' }">{{ match ($market['what']) {
                        MarketDrafts::ADDED => translate('will_be_added_as_a_draft'),
                        MarketDrafts::COMPLETED => translate('what_is_empty_will_be_filled'),
                        default => translate('stays_as_it_is'),
                    } }}</x-k.badge>
                </header>
                @if ($market['why'])
                    <p class="k-toward__note" role="note" data-why="{{ $market['why'] }}"><x-k.icon name="info" :size="17" />{{ match ($market['why']) {
                        'retired' => translate('it_was_retired_and_is_not_taken_back_by_a_draft'),
                        'past_being_a_draft' => translate('it_was_marked_ready_opened_or_stopped_by_a_person_and_a_draft_changes_nothing_about_it'),
                        'its_path_is_taken' => translate('another_market_has_its_path_already'),
                        default => translate('the_configuration_of_the_server_describes_it_already'),
                    } }}</p>
                @endif
                <x-k.facts lines>
                    <div><dt>{{ translate('path') }}</dt><dd dir="ltr">/{{ $market['draft']['path'] }}</dd></div>
                    <div><dt>{{ translate('currency') }}</dt><dd class="k-num" dir="ltr">{{ $market['draft']['currency'] }}</dd></div>
                    <div><dt>{{ translate('time_zone') }}</dt><dd dir="ltr">{{ $market['draft']['timezone'] }}</dd></div>
                    <div><dt>{{ translate('dialling_code') }}</dt><dd class="k-num" dir="ltr">+{{ $market['draft']['phone']['country_code'] }}</dd></div>
                    @if (array_sum($market['places']) > 0)
                        <div><dt>{{ translate('governorates_and_cities_to_add') }}</dt><dd class="k-num" data-places>{{ $market['places']['regions'] }} / {{ $market['places']['cities'] }}</dd></div>
                    @endif
                    @if ($market['customer_email'])
                        <div><dt>{{ translate('email_of_the_customer') }}</dt><dd data-customer-email="{{ $market['customer_email']->value }}">{{ $market['customer_email']->label() }}</dd></div>
                    @endif
                    @if ($market['given'] !== [])
                        <div><dt>{{ translate('will_be_filled') }}</dt><dd data-given="{{ implode(' ', array_keys($market['given'])) }}">{{ implode(', ', array_map(MarketDrafts::nameOfField(...), array_keys($market['given']))) }}</dd></div>
                    @endif
                    @if ($market['differences'] !== [])
                        <div><dt>{{ translate('differs_from_the_draft_and_stays_as_a_person_wrote_it') }}</dt><dd data-differs="{{ implode(' ', array_keys($market['differences'])) }}">{{ implode(', ', array_map(MarketDrafts::nameOfField(...), array_keys($market['differences']))) }}</dd></div>
                    @endif
                </x-k.facts>
                @foreach ($market['notes'] as $note)
                    <p class="k-toward__note"><x-k.icon name="info" :size="17" />{{ $note }}</p>
                @endforeach
            </article>
        @endforeach
        </div>

        <x-k.part :title="translate('what_a_draft_never_holds')">
            <p>{{ translate('no_company_tax_price_exchange_rate_shipping_cost_or_payment_account_is_laid_because_each_is_given_by_the_person_who_has_the_say_over_it_in_the_setup_of_the_market') }}</p>
        </x-k.part>
    </div>
@endsection
