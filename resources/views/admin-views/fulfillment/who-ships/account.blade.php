@php
    use App\Http\Controllers\Admin\OperationalCosts\TermsOfAContract;
    use App\Services\Fulfillment\Centre\NameOfACountry;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Storefront\ProductCountry;

    $row = $standing->row;
    $at = [$standing->account->provider, $standing->account->id];
    $to = static fn (string $step): string => route('admin.fulfillment-providers.who-ships.' . $step, $at);
    $rights = app(LogisticsRights::class);
    $mayChange = $rights->may(right: LogisticsRight::Accounts, country: $row->storefront_country);
    $mayWriteKeys = $rights->may(right: LogisticsRight::Secrets, country: $row->storefront_country);
    $left = collect($steps)->where('isDone', false);
    $day = static fn (mixed $date): string => $date ? dateForItsReaders(date: $date, format: 'j F Y') : '';
@endphp
@extends('layouts.admin.app')

@section('title', $standing->name())

@section('content')
    <div class="content container-fluid k-card-of-account">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'account'])

        <section class="k-pane k-night k-stage k-berth">
            @include('admin-views.fulfillment.partials._rings', ['joined' => $stands->isWorking()])
            <div class="k-berth__said">
                <h2>{{ translate($stands->labelKey()) }}</h2>
                @if ($row->isStopped())
                    <p>{{ $row->stopped_because }} <time>{{ $day($row->stopped_at) }}</time></p>
                @else
                    <p>{{ $left->isEmpty() ? translate('nothing_is_missing') : translate('the_next_step') . ': ' . translate('step_' . $left->first()['key']) }}</p>
                @endif
                <p>{{ translate('last_look_at_the_account') }}: {{ $row->checked_at ? $row->check_said . ' (' . $row->checked_at->diffForHumans() . ')' : translate('never') }}</p>
            </div>
            <ol class="k-berth__steps">
                @foreach ($steps as $step)
                    <li @class(['is-done' => $step['isDone']])><x-k.icon :name="$step['isDone'] ? 'check-circle' : 'clock'" :size="18" /><span>{{ translate('step_' . $step['key']) }}</span><small>{{ translate($step['isDone'] ? 'step_is_done' : 'step_is_left') }}</small></li>
                @endforeach
            </ol>
            @if ($mayChange)
                <div class="k-berth__do">
                    <form method="POST" action="{{ $to('check') }}">@csrf<x-k.button variant="primary" type="submit" icon="pulse">{{ translate('look_at_the_account_now') }}</x-k.button><small>{{ translate('it_reads_and_makes_nothing_there') }}</small></form>
                    @if ($row->isStopped())
                        <form method="POST" action="{{ $to('go-on') }}">@csrf<x-k.step-up id="k-go-on" action="integration_switch" /><x-k.button variant="secondary" type="submit">{{ translate('let_bookings_go_on') }}</x-k.button></form>
                    @else
                        <x-k.button variant="secondary" data-bs-toggle="modal" data-bs-target="#k-stop">{{ translate('stop_new_bookings_now') }}</x-k.button>
                    @endif
                </div>
            @endif
        </section>

        <x-k.bench>
            <form method="POST" action="{{ $to('update') }}" class="k-pane k-sheet" autocomplete="off">
                @csrf
                <fieldset @disabled(!$mayChange)>
                    <x-k.part :title="translate('whose_account_it_is')">
                        <x-k.line :label="translate('name_of_the_account')" for="name" required><input class="form-control" id="name" name="name" maxlength="120" required value="{{ old('name', $row->name) }}"></x-k.line>
                        <x-k.line :label="translate('shop_of_the_account')" for="storefront_country" kind="middle">
                            <select class="form-select" id="storefront_country" name="storefront_country"><option value="">{{ translate('of_no_single_market') }}</option>@foreach (ProductCountry::offered() as $market)<option value="{{ $market }}" @selected(old('storefront_country', $row->storefront_country) === $market)>{{ ProductCountry::label(country: $market) }}</option>@endforeach</select>
                        </x-k.line>
                        <x-k.line :label="translate('company_of_ours_in_the_contract')" for="legal_entity_id" kind="middle">
                            <select class="form-select" id="legal_entity_id" name="legal_entity_id"><option value="">{{ translate('not_written_down') }}</option>@foreach ($companies as $company)<option value="{{ $company->id }}" @selected((int) old('legal_entity_id', $row->legal_entity_id) === $company->id)>{{ $company->legal_name }} ({{ $company->country }})</option>@endforeach</select>
                        </x-k.line>
                        <x-k.line :label="translate('number_of_ours_at_the_company')" for="merchant_number" kind="middle"><input class="form-control" dir="ltr" id="merchant_number" name="merchant_number" maxlength="100" value="{{ old('merchant_number', $row->merchant_number) }}"></x-k.line>
                    </x-k.part>
                    <x-k.part :title="translate('contract')" :lead="translate('another_number_or_version_is_proved_anew')">
                        @foreach (['contract_number' => ['contract_number', 100], 'contract_version' => ['version_of_the_contract', 40], 'plan' => ['plan_of_the_account', 120]] as $field => [$word, $most])
                            <x-k.line :label="translate($word)" :for="$field" kind="middle"><input class="form-control" id="{{ $field }}" name="{{ $field }}" maxlength="{{ $most }}" value="{{ old($field, $row->$field) }}"></x-k.line>
                        @endforeach
                        @foreach (['contract_from' => 'from_day', 'contract_until' => 'until_day'] as $field => $word)
                            <x-k.line :label="translate($word)" :for="$field" kind="middle"><input class="form-control" type="date" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $row->$field?->toDateString()) }}"></x-k.line>
                        @endforeach
                    </x-k.part>
                    <x-k.part :title="translate('currencies_of_the_account')" :lead="translate('currencies_of_the_account_help')">
                        @foreach (['catalogue_currency', 'parcel_currency', 'cash_currency', 'settlement_currency'] as $field)
                            <x-k.line :label="translate($field)" :for="$field" kind="middle"><input class="form-control" dir="ltr" id="{{ $field }}" name="{{ $field }}" maxlength="3" value="{{ old($field, $row->$field) }}"></x-k.line>
                        @endforeach
                    </x-k.part>
                </fieldset>
                @if ($errors->any())<p class="k-held" role="alert"><x-k.icon name="alert" :size="18" /><span>{{ sideBySide($errors->all()) }}</span></p>@endif
                @if ($mayChange)
                    <x-k.step-up id="k-facts" action="credential_change" />
                    <x-k.save><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button></x-k.save>
                @endif
            </form>

            <x-slot:side>
                <x-k.pane class="k-side-of-account" :title="translate('keys_of_the_account')">
                    @if ($mayWriteKeys && $keys !== [])
                        <form method="POST" action="{{ $to('keys') }}" class="k-beside" autocomplete="off">
                            @csrf
                            @foreach ($keys as $key => $isStored)
                                <x-k.field :label="translateIfKnown('setting_' . $key) === 'setting_' . $key ? Str::headline($key) : translate('setting_' . $key)" :for="'k-key-' . $key">
                                    <input class="form-control" type="password" dir="ltr" id="k-key-{{ $key }}" name="secrets[{{ $key }}]" autocomplete="new-password" placeholder="{{ $isStored ? '•••••••• (' . translate('configured') . ')' : '' }}">
                                    @if ($isStored)<label class="k-beside__forget"><input class="form-check-input" type="checkbox" name="forget[]" value="{{ $key }}"> {{ translate('forget_this_key') }}</label>@endif
                                </x-k.field>
                            @endforeach
                            <x-k.step-up id="k-keys" action="credential_change" />
                            <x-k.button variant="secondary" type="submit">{{ translate('store_the_keys') }}</x-k.button>
                        </form>
                    @else
                        <p class="k-note">{{ translate($keys === [] ? 'this_company_has_no_link_built_yet' : 'the_keys_are_shown_to_whoever_was_given_that_right') }}</p>
                    @endif
                </x-k.pane>
                <x-k.pane class="k-side-of-account" :title="translate('proof_of_the_contract')">
                    @if ($row->contract_proved_at)
                        <x-k.facts lines :items="[[translate('where_the_proof_is'), $row->contract_proof], [translate('seen_on'), $day($row->contract_proved_at)]]" />
                    @elseif ($mayChange)
                        <form method="POST" action="{{ $to('contract') }}" class="k-beside">
                            @csrf
                            <x-k.field :label="translate('where_the_proof_is')" for="k-proof" :hint="translate('where_the_proof_is_help')" :error="$errors->first('proof')" required><input class="form-control" id="k-proof" name="proof" maxlength="500" required value="{{ old('proof') }}"></x-k.field>
                            <x-k.button variant="secondary" type="submit">{{ translate('i_saw_the_contract') }}</x-k.button>
                        </form>
                    @else
                        <p class="k-note">{{ translate('nobody_has_proved_it_yet') }}</p>
                    @endif
                </x-k.pane>
                @if ($mayReadCosts)
                    <x-k.pane class="k-side-of-account k-beside" :title="translate('prices_of_the_account')">
                        @if ($prices === null)
                            <p class="k-note">{{ translate('no_contract_with_this_company_is_written') }}</p>
                        @else
                            <x-k.facts lines :items="array_merge([[translate('Currency'), $prices->currency], [translate('from_day'), $day($prices->effective_from)], [translate('until_day'), $day($prices->effective_to)]], TermsOfAContract::inWords(contract: $prices))" />
                            <x-k.button variant="link" :href="route('admin.operational-costs.contracts.show', $prices->id)">{{ strtr(translate('the_contract_in_its_version'), [':number' => $prices->version]) }}</x-k.button>
                        @endif
                        @if ($prices?->provider_code !== $codeOfThePrices)
                            @if ($prices)<p class="k-note">{{ translate('these_prices_are_of_the_whole_company') }}</p>@endif
                            <x-k.button variant="secondary" :href="route('admin.operational-costs.contracts.create', ['provider_code' => $codeOfThePrices, 'party_name' => $row->name])">{{ translate('write_prices_for_this_account') }}</x-k.button>
                        @endif
                    </x-k.pane>
                @endif
                @if ($storage !== null)@include('admin-views.fulfillment.who-ships._storage')@endif
                <x-k.pane class="k-side-of-account" :title="translate('at_the_company')">
                    <x-k.facts lines :items="[
                        [translate('branch'), $branch ? translateIfKnown($branch->labelKey) : $row->branch],
                        [translate('country'), NameOfACountry::of($row->country)],
                        [translate('environment'), translate($row->environment->labelKey())],
                        [translate('document_read'), $branch?->evidence?->source],
                        [translate('seen_on'), $day($branch?->evidence?->readOn)],
                    ]" />
                    @if ($missing !== [])
                        <h3 class="k-beside__name">{{ translate('asked_of_the_company') }}</h3>
                        <ul class="k-beside__list">@foreach ($missing as $what)<li>{{ translateIfKnown($what) }}</li>@endforeach</ul>
                    @endif
                    <h3 class="k-beside__name">{{ translate('warehouses_and_pickup_places') }}</h3>
                    @if ($places->isEmpty())
                        <p class="k-note">{{ translate('no_place_is_written_down_yet') }}</p>
                    @else
                        <ul class="k-beside__list">@foreach ($places as $place)<li><b><bdi>{{ $place->name }}</bdi></b> {{ translate($place->pattern->labelKey()) }}</li>@endforeach</ul>
                    @endif
                    <h3 class="k-beside__name">{{ translate('what_was_read_from_the_company') }}</h3>
                    @if ($readings->isEmpty())
                        <p class="k-note">{{ translate('nothing_has_run_yet') }}</p>
                    @else
                        <x-k.facts lines :items="$readings->map(static fn ($reading): array => [translateIfKnown('capability_' . $reading->capability), $reading->last_error && !$reading->last_success_at?->gt($reading->last_failure_at) ? $reading->last_error : ($reading->last_success_at?->diffForHumans() ?? translate('never'))])->all()" />
                    @endif
                </x-k.pane>
                @if ($mayChange)
                    <form method="POST" action="{{ $to('turn') }}" class="k-pane k-beside k-beside--turn">
                        @csrf
                        <input type="hidden" name="enabled" value="{{ $row->enabled ? 0 : 1 }}">
                        <p><b>{{ translate($row->enabled ? 'the_account_is_on' : 'the_account_is_off') }}</b> {{ translate('on_opens_nothing_by_itself') }}</p>
                        <x-k.step-up id="k-turn" action="integration_switch" />
                        <x-k.button variant="secondary" type="submit">{{ translate($row->enabled ? 'switch_it_off' : 'switch_it_on') }}</x-k.button>
                    </form>
                @endif
            </x-slot:side>
        </x-k.bench>
        @if ($history !== [])
            <x-k.pane class="k-changes" :title="translate('who_changed_what_of_the_account')">
                @foreach (array_filter([array_slice($history, 0, 5), array_slice($history, 5)]) as $part)
                    @unless ($loop->first)<details><summary>{{ translate('what_was_before') }}</summary>@endunless
                    <x-k.story>
                        @foreach ($part as $line)
                            <x-k.moment :name="$line['what']" :when="sideBySide([$line['when'], $line['who']])">{{ $line['more'] }}</x-k.moment>
                        @endforeach
                    </x-k.story>
                    @unless ($loop->first)</details>@endunless
                @endforeach
            </x-k.pane>
        @endif
    </div>

    @if ($mayChange && !$row->isStopped())
        <x-k.dialog id="k-stop" :title="translate('stop_new_bookings_now')" :of="$standing->name()" :lead="translate('stop_new_bookings_help')" size="narrow">
            <form method="POST" action="{{ $to('stop') }}">
                @csrf
                <x-k.field :label="translate('why_is_it_stopped')" for="k-because" required><input class="form-control" id="k-because" name="because" maxlength="250" required></x-k.field>
                <div class="k-dialog__foot"><x-k.button variant="danger" type="submit">{{ translate('stop_new_bookings_now') }}</x-k.button></div>
            </form>
        </x-k.dialog>
    @endif
@endsection
