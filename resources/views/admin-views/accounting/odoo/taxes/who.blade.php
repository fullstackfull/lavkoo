@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\Accounting\OdooTaxFigures')
@use('App\Services\Odoo\Taxes\TaxWords')
@use('App\Services\Odoo\Taxes\Who\TaxAnswers')

@section('title', translate('tax_who_sells_and_pays'))

@php
    $of = ['country' => $country];
    $seats = [TaxAnswers::BY_THE_CHANNEL, TaxAnswers::BY_OUR_COMPANY, TaxAnswers::BY_THE_SELLER, TaxAnswers::NOT_DECIDED];
    $ways = [TaxAnswers::SPLIT => [TaxAnswers::BY_THE_CHANNEL, TaxAnswers::BY_OUR_COMPANY, TaxAnswers::BY_THE_SELLER], TaxAnswers::BY_REGISTRATION => [TaxAnswers::BY_OUR_COMPANY, TaxAnswers::BY_THE_SELLER]];
    $seatsOf = static fn (?string $answer): array => $ways[$answer ?? ''] ?? [$answer ?? TaxAnswers::NOT_DECIDED];
@endphp

@section('content')
    <x-k.area name="odoo-taxes" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_who_sells_and_pays')" :subtitle="TaxWords::country($country)" />
        @include('admin-views.accounting.odoo.taxes._menu', ['companies' => null])
        <x-k.tabs :items="collect($countries)->map(fn (string $code): array => ['label' => TaxWords::country($code), 'href' => route('admin.accounting.odoo.taxes.who', ['country' => $code]), 'active' => $code === $country])->all()" />

        <section class="k-pane k-night k-stage k-tax k-tax--file" aria-labelledby="k-tax-name">
            <div>
                <h2 id="k-tax-name">{{ translate('tax_who_pays_here') }}</h2>
                <div class="k-tax__figure"><b class="k-num">{{ $open }}</b><span>{{ translate('tax_answers_that_are_open') }}</span></div>
                <p>{{ translate('tax_who_decides_help') }}</p>
            </div>
            <table class="k-tax-seats">
                <thead><tr><td></td>@foreach ($seats as $seat)<th scope="col">{{ TaxWords::say('tax_seat_' . $seat) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($channels as $channel)
                        <tr><th scope="row">{{ TaxWords::channel($channel['key']) }}</th>@foreach ($seats as $seat)<td>@if (in_array($seat, $seatsOf($channel['answer']), true))<i class="is-{{ $seat }}"></i><span class="visually-hidden">{{ translate('yes') }}</span>@endif</td>@endforeach</tr>
                    @endforeach
                    @if ($shops)
                        <tr><th scope="row">{{ translate('tax_goods_of_our_sellers') }}</th>@foreach ($seats as $seat)<td>@if (in_array($seat, $seatsOf($sellers['answer']), true))<i class="is-{{ $seat }}"></i><span class="visually-hidden">{{ translate('yes') }}</span>@endif</td>@endforeach</tr>
                    @endif
                </tbody>
            </table>
        </section>

        <div class="k-tax-sheet">
            <x-k.contents of="tax-sheet" />
            <div class="k-pane k-sheet" id="tax-sheet">
                @if ($shops)
                    <x-k.part :title="translate('tax_company_that_sells')" :lead="translate('tax_company_that_sells_help')">
                        @foreach ($shops as $shop)
                            <div class="k-tax-shop">
                                <h3>{{ TaxWords::country($shop['key']) }} <x-k.badge :tone="$shop['chosen'] ? 'success' : 'warning'">{{ $shop['chosen']->legal_name ?? translate('tax_seat_not_decided') }}</x-k.badge></h3>
                                @if ($shop['companies']->isNotEmpty())
                                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.choose', $of) }}">
                                        @csrf
                                        <input type="hidden" name="storefront" value="{{ $shop['key'] }}">
                                        <fieldset class="k-tax-options">
                                            <legend class="visually-hidden">{{ translate('tax_company_that_sells') }}</legend>
                                            @foreach ($shop['companies'] as $company)
                                                <div>
                                                    <label><input class="form-check-input" type="radio" name="company" value="{{ $company->id }}" @checked($shop['chosen']?->id === $company->id)> <b><bdi>{{ $company->legal_name }}</bdi></b>
                                                        <small>{{ translate('tax_registered_in') }}: {{ $company->registered_in ? TaxWords::country($company->registered_in) : translate('tax_seat_not_decided') }}. {{ translate($company->legal_entity_id ? 'tax_company_is_in_the_books' : 'tax_company_is_not_in_the_books') }}</small>
                                                        @foreach ($company->registrations as $registration)<small>{{ TaxWords::country($registration->country) }}: {{ TaxWords::say('tax_registration_' . $registration->state->value) }} <span dir="ltr">{{ OdooTaxFigures::days($registration) }}</span></small>@endforeach</label>
                                                </div>
                                            @endforeach
                                            <div><label><input class="form-check-input" type="radio" name="company" value="" @checked($shop['chosen'] === null)> <b>{{ translate('tax_seat_not_decided') }}</b> <small>{{ translate('tax_not_decided_means') }}</small></label></div>
                                        </fieldset>
                                        <div class="k-tax-from"><x-k.field :label="translate('tax_from_the_day')" :for="'choose-' . $shop['key']" required><input class="form-control" type="date" id="choose-{{ $shop['key'] }}" name="begins_on" value="{{ $day }}" required></x-k.field><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                                    </form>
                                @endif
                                <details class="k-tax-more" @if ($shop['companies']->isEmpty()) open @endif>
                                    <summary>{{ translate('tax_add_a_company') }}</summary>
                                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.company', $of) }}">
                                        @csrf
                                        <input type="hidden" name="storefront" value="{{ $shop['key'] }}">
                                        <div class="k-fields">
                                            <x-k.field :label="translate('tax_company_name')" :for="'name-' . $shop['key']" required><input class="form-control" id="name-{{ $shop['key'] }}" name="legal_name" maxlength="190" required></x-k.field>
                                            <x-k.field :label="translate('tax_registered_in')" :for="'in-' . $shop['key']" :hint="translate('tax_country_code_help')"><input class="form-control" id="in-{{ $shop['key'] }}" name="registered_in" dir="ltr" maxlength="2" pattern="[A-Z]{2}"></x-k.field>
                                            <x-k.field :label="translate('tax_company_of_the_books')" :for="'books-' . $shop['key']" :hint="translate('tax_company_of_the_books_help')"><select class="form-select" id="books-{{ $shop['key'] }}" name="books_company"><option value="">{{ translate('tax_none_of_them') }}</option>@foreach ($booksCompanies as $books)<option value="{{ $books->id }}">{{ $books->legal_name }}</option>@endforeach</select></x-k.field>
                                            <x-k.field :label="translate('tax_note')" :for="'note-' . $shop['key']"><input class="form-control" id="note-{{ $shop['key'] }}" name="note" maxlength="500"></x-k.field>
                                        </div>
                                        <button class="k-btn k-btn--secondary" type="submit">{{ translate('tax_add_a_company') }}</button>
                                    </form>
                                </details>
                                @if ($shop['companies']->whereNull('legal_entity_id')->isNotEmpty())
                                    <details class="k-tax-more">
                                        <summary>{{ translate('tax_add_registration') }}</summary>
                                        @include('admin-views.accounting.odoo.taxes._party-registration', ['party' => 'selling_company', 'parties' => $shop['companies']->whereNull('legal_entity_id')->pluck('legal_name', 'id'), 'id' => 'reg-' . $shop['key'], 'asksCountry' => true])
                                    </details>
                                @endif
                            </div>
                        @endforeach
                    </x-k.part>
                @endif

                <x-k.part :title="translate('tax_who_pays_on_each_channel')" :lead="translate('tax_who_pays_on_each_channel_help')">
                    @foreach ($channels as $channel)
                        <details class="k-tax-channel">
                            <summary><b>{{ TaxWords::channel($channel['key']) }}</b><x-k.badge :tone="$channel['isAnswered'] ? 'success' : 'warning'">{{ TaxWords::say('tax_seat_' . ($channel['answer'] ?? 'not_decided')) }}</x-k.badge></summary>
                            @include('admin-views.accounting.odoo.taxes._suggestions', ['suggestions' => $channel['suggestions']])
                            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.channel', $of) }}">
                                @csrf
                                <input type="hidden" name="channel" value="{{ $channel['key'] }}">
                                @include('admin-views.accounting.odoo.taxes._options', ['options' => array_values(array_filter(TaxAnswers::COLLECTORS, fn (string $option): bool => !$channel['isOurs'] || $option !== TaxAnswers::BY_THE_CHANNEL)), 'standing' => $channel['answer'], 'offered' => $channel['offered'], 'means' => 'tax_collector_'])
                                <fieldset class="k-tax-parts">
                                    <legend>{{ translate('tax_when_it_is_split') }}</legend>
                                    <div class="k-fields">
                                        @foreach ($channel['parts'] as $kind => $who)
                                            <x-k.field :label="TaxWords::say('tax_part_' . $kind)" :for="$channel['key'] . '-' . $kind"><select class="form-select" id="{{ $channel['key'] }}-{{ $kind }}" name="parts[{{ $kind }}]"><option value="">{{ translate('tax_seat_not_decided') }}</option>@foreach ([TaxAnswers::BY_THE_CHANNEL, TaxAnswers::BY_OUR_COMPANY, TaxAnswers::BY_THE_SELLER] as $seat)@continue($channel['isOurs'] && $seat === TaxAnswers::BY_THE_CHANNEL)<option value="{{ $seat }}" @selected($who === $seat)>{{ TaxWords::say('tax_seat_' . $seat) }}</option>@endforeach</select></x-k.field>
                                        @endforeach
                                    </div>
                                </fieldset>
                                @include('admin-views.accounting.odoo.taxes._from-the-day', ['id' => 'day-' . $channel['key']])
                            </form>
                        </details>
                    @endforeach
                    <details class="k-tax-channel">
                        <summary><b>{{ translate('tax_another_channel') }}</b></summary>
                        <form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.channel', $of) }}">
                            @csrf
                            <x-k.field :label="translate('tax_channel_name')" for="another" :hint="translate('tax_channel_name_help')" required><input class="form-control" id="another" name="channel" dir="ltr" maxlength="24" pattern="[a-z0-9_\-]+" required></x-k.field>
                            @include('admin-views.accounting.odoo.taxes._options', ['options' => TaxAnswers::COLLECTORS, 'standing' => null, 'offered' => null, 'means' => 'tax_collector_'])
                            @include('admin-views.accounting.odoo.taxes._from-the-day', ['id' => 'day-another'])
                        </form>
                    </details>
                </x-k.part>

                @if ($shops)
                    <x-k.part :title="translate('tax_goods_of_our_sellers')" :lead="translate('tax_goods_of_our_sellers_help')">
                        @include('admin-views.accounting.odoo.taxes._suggestions', ['suggestions' => $sellers['suggestions']])
                        <form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.sellers', $of) }}">
                            @csrf
                            @if (count($shops) > 1)
                                <x-k.field :label="translate('tax_which_shop')" for="sellers-shop"><select class="form-select" id="sellers-shop" name="storefront"><option value="">{{ translate('tax_every_shop_here') }}</option>@foreach ($shops as $shop)<option value="{{ $shop['key'] }}">{{ TaxWords::country($shop['key']) }}</option>@endforeach</select></x-k.field>
                            @endif
                            @include('admin-views.accounting.odoo.taxes._options', ['options' => TaxAnswers::DEBTORS, 'standing' => $sellers['answer'], 'offered' => TaxAnswers::BY_OUR_COMPANY, 'means' => 'tax_debtor_'])
                            @include('admin-views.accounting.odoo.taxes._from-the-day', ['id' => 'day-sellers'])
                        </form>
                        @if ($sellers['exceptions']->isNotEmpty())
                            <x-k.facts lines>
                                @foreach ($sellers['exceptions'] as $exception)
                                    <div><dt>@if ($exception['seller_id']){{ translate('tax_seller') }} <span class="k-num">{{ $exception['seller_id'] }}</span> <bdi>{{ $sellers['names'][$exception['seller_id']] ?? '' }}</bdi>@endif @if ($exception['storefront']){{ TaxWords::country($exception['storefront']) }}@endif</dt><dd>{{ TaxWords::say('tax_seat_' . $exception['answer']) }}</dd></div>
                                @endforeach
                            </x-k.facts>
                        @endif
                        <details class="k-tax-more">
                            <summary>{{ translate('tax_another_answer_for_one_seller') }}</summary>
                            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.sellers', $of) }}">
                                @csrf
                                <x-k.field :label="translate('tax_seller_number')" for="one-seller" required><input class="form-control" type="number" min="1" id="one-seller" name="seller_id" required></x-k.field>
                                @include('admin-views.accounting.odoo.taxes._options', ['options' => [...TaxAnswers::DEBTORS, TaxAnswers::AS_THE_REST], 'standing' => null, 'offered' => null, 'means' => 'tax_debtor_'])
                                @include('admin-views.accounting.odoo.taxes._from-the-day', ['id' => 'day-one-seller'])
                            </form>
                        </details>
                        @if ($sellers['asksForRegistrations'])
                            <h3 class="k-tax-open">{{ translate('tax_sellers_without_a_registration') }} <span class="k-num">{{ $sellers['missing']->count() }}</span></h3>
                            <p class="k-tax__note">{{ translate('tax_sellers_without_a_registration_help') }}</p>
                            @if ($sellers['missing']->isNotEmpty())
                                <ul class="k-tax__missing">@foreach ($sellers['missing'] as $seller)<li><span class="k-num">{{ $seller['id'] }}</span> <bdi>{{ $seller['name'] }}</bdi></li>@endforeach</ul>
                            @endif
                        @endif
                        <details class="k-tax-more">
                            <summary>{{ translate('tax_registration_of_a_seller') }}</summary>
                            @include('admin-views.accounting.odoo.taxes._party-registration', ['party' => 'seller', 'parties' => null, 'id' => 'reg-seller', 'asksCountry' => false])
                        </details>
                    </x-k.part>
                @endif

                <x-k.part :title="translate('tax_answer_side')" :lead="translate('tax_answer_side_help')">
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.side', $of) }}">
                        @csrf
                        <fieldset class="k-tax-options">
                            <legend class="visually-hidden">{{ translate('tax_answer_side') }}</legend>
                            @foreach (TaxAnswers::SIDES as $choice)<div><label><input class="form-check-input" type="radio" name="side" value="{{ $choice }}" @checked($side === $choice)> <b>{{ TaxWords::say('tax_side_' . $choice) }}</b> <small>{{ TaxWords::say('tax_side_' . $choice . '_means') }}</small></label></div>@endforeach
                        </fieldset>
                        <div class="k-tax-from"><x-k.field :label="translate('tax_from_the_day')" for="day-side" required><input class="form-control" type="date" id="day-side" name="begins_on" value="{{ $day }}" required></x-k.field><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                    </form>
                </x-k.part>

                @if ($history->isNotEmpty())
                    <x-k.part :title="translate('tax_answers_through_time')" :lead="translate('tax_answers_through_time_help')">
                        <x-k.facts lines>
                            @foreach ($history as $row)
                                <div><dt>{{ TaxWords::say('tax_about_' . $row->about) }}@if ($row->channel): {{ TaxWords::channel($row->channel) }}@endif @if ($row->sale_kind)({{ TaxWords::say('tax_part_' . $row->sale_kind) }})@endif @if ($row->seller_id){{ translate('tax_seller') }} <span class="k-num">{{ $row->seller_id }}</span>@endif @if ($row->storefront){{ TaxWords::country($row->storefront) }}@endif</dt>
                                    <dd>{{ $row->about === TaxAnswers::SELLING_COMPANY && ctype_digit($row->answer) ? ($companyNames[(int) $row->answer] ?? $row->answer) : TaxWords::say(($row->about === TaxAnswers::SIDE ? 'tax_side_' : 'tax_seat_') . $row->answer) }} <span dir="ltr">{{ $row->begins_on->format('Y-m-d') }}</span>@if ($row->reason) <small><bdi>{{ $row->reason }}</bdi></small>@endif</dd></div>
                            @endforeach
                        </x-k.facts>
                    </x-k.part>
                @endif
            </div>
        </div>
    </div>
@endsection
