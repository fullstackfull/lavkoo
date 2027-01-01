@php
    use App\Enums\Payments\PaymentChannel;
    use App\Enums\Payments\PaymentMethodKind;
    use App\Http\Requests\Admin\Payments\SettlementProfileRequest;
    use App\Services\Payments\Settlements\Enums\Book;
    use App\Services\Payments\Settlements\Enums\ChargedFor;
    use App\Services\Payments\Settlements\Enums\ChargedHow;
    use App\Services\Payments\Settlements\Enums\Cycle;
    use App\Services\Payments\Settlements\Enums\Origin;
    use App\Services\Payments\Settlements\Enums\ProfileState;

    $state = $profile->state ?? ProfileState::Draft;
    $isDraft = $state === ProfileState::Draft && $mayDecide;
    $short = static fn (mixed $figure): string => $figure === null ? '' : (str_contains((string) $figure, '.') ? rtrim(rtrim((string) $figure, '0'), '.') : (string) $figure);
    $said = static fn (string $name, mixed $stands = null) => old($name, $stands ?? $profile->{$name});
    $charges = old('charges') ?? $profile->tariffs->map(static fn ($tariff) => ['charged_for' => $tariff->charged_for->value, 'method' => $tariff->method->value, 'percent' => $short($tariff->percent), 'fixed' => $short($tariff->fixed), 'least' => $short($tariff->least),
        'most' => $short($tariff->most), 'tax_percent' => $short($tariff->tax_percent), 'steps' => $tariff->steps] + $tariff->only(['way', 'programme', 'origin', 'is_given_back']))->all();
    $rows = $isDraft ? array_pad($charges, min(SettlementProfileRequest::CHARGES, count($charges) + 2), []) : $charges;
@endphp
@extends('layouts.admin.app')

@section('title', $profile->exists ? $profile->name : translate('write_new_rules'))

@section('content')
    <x-k.area name="payment-settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="$profile->exists ? $profile->name : translate('write_new_rules')" :subtitle="$profile->account?->label" :back="route('admin.payment-settlements.accounts.show', $profile->merchant_account_id)" :back-label="$profile->account?->label">
            <x-slot:actions><x-k.badge :tone="['approved' => 'success', 'proposed' => 'info'][$state->value] ?? 'neutral'">{{ $state->inWords() }}</x-k.badge></x-slot:actions>
        </x-k.page-header>

        @if ($errors->any())<p class="k-field__error" role="alert">{{ $errors->first() }}</p>@endif

        @if ($profile->exists && $mayDecide)
            <div class="k-settle__answers">
                @if ($state === ProfileState::Draft)
                    <form method="POST" action="{{ route('admin.payment-settlements.profiles.propose', $profile->id) }}">@csrf<button class="k-btn k-btn--primary" type="submit">{{ translate('propose_these_rules') }}</button></form>
                    <p class="k-note">{{ translate('save_what_you_changed_before_you_propose_it') }}</p>
                @elseif ($state === ProfileState::Proposed)
                    @if ($isMine)
                        <p class="k-note">{{ translate('another_person_has_to_agree_to_it') }}</p>
                    @else
                        <form method="POST" action="{{ route('admin.payment-settlements.profiles.approve', $profile->id) }}">@csrf<x-k.step-up id="approve-rules" /><button class="k-btn k-btn--primary" type="submit">{{ translate('agree_to_it') }}</button></form>
                    @endif
                    <form method="POST" action="{{ route('admin.payment-settlements.profiles.send-back', $profile->id) }}">@csrf<button class="k-btn k-btn--secondary" type="submit">{{ translate('make_it_a_draft_again') }}</button></form>
                @else
                    <form method="POST" action="{{ route('admin.payment-settlements.profiles.again', $profile->id) }}">@csrf<button class="k-btn k-btn--primary" type="submit">{{ translate('change_them_from_a_later_day') }}</button></form>
                    <form class="k-settle__day" method="POST" action="{{ route('admin.payment-settlements.profiles.end', $profile->id) }}">@csrf
                        <x-k.field :label="translate('last_day_they_hold')" for="k-rules-end"><input class="form-control" type="date" id="k-rules-end" name="day" value="{{ $profile->ends_on?->toDateString() }}" required></x-k.field>
                        <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                    </form>
                    <form class="k-settle__day" method="POST" action="{{ route('admin.payment-settlements.profiles.close', $profile->id) }}">@csrf
                        <x-k.field :label="translate('books_closed_until')" for="k-rules-close" :hint="translate('it_is_not_opened_again')"><input class="form-control" type="date" id="k-rules-close" name="day" max="{{ today()->toDateString() }}" value="{{ $profile->closed_until?->toDateString() }}" required></x-k.field>
                        <x-k.step-up id="close-books" />
                        <button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button>
                    </form>
                @endif
            </div>
        @endif

        <form class="k-settle__rules" method="POST" action="{{ $profile->exists ? route('admin.payment-settlements.profiles.update', $profile->id) : route('admin.payment-settlements.profiles.store', $profile->merchant_account_id) }}">
            @csrf
            <fieldset @disabled(!$isDraft)>
                <x-k.pane :title="translate('what_they_hold_for')">
                    <div class="k-fields">
                        <x-k.field :label="translate('name')" for="name" :error="$errors->first('name')" required><input class="form-control" type="text" id="name" name="name" maxlength="150" value="{{ $said('name') }}" required></x-k.field>
                        <x-k.field :label="translate('first_day')" for="starts_on" :error="$errors->first('starts_on')" required><input class="form-control" type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', $profile->starts_on?->toDateString()) }}" required></x-k.field>
                        <x-k.field :label="translate('market')" for="market" :error="$errors->first('market')">
                            <select class="form-select" id="market" name="market"><option value="">{{ translate('all') }}</option>@foreach ($markets as $key => $name)<option value="{{ $key }}" @selected($said('market') === $key)>{{ $name }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('currency_the_customer_pays_in')" for="currency" :error="$errors->first('currency')" :hint="translate('empty_means_every_currency')"><input class="form-control" type="text" id="currency" name="currency" maxlength="3" dir="ltr" value="{{ $said('currency') }}"></x-k.field>
                        <x-k.field :label="translate('company')" for="company_id" :error="$errors->first('company_id')">
                            <select class="form-select" id="company_id" name="company_id"><option value="">{{ translate('all') }}</option>@foreach ($companies as $id => $name)<option value="{{ $id }}" @selected((int) $said('company_id') === $id)>{{ $name }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('where_it_was_paid')" for="channel" :error="$errors->first('channel')">
                            <select class="form-select" id="channel" name="channel"><option value="">{{ translate('all') }}</option>@foreach (PaymentChannel::cases() as $channel)<option value="{{ $channel->value }}" @selected($said('channel') === $channel->value)>{{ translate('paid_through_' . $channel->value) }}</option>@endforeach</select>
                        </x-k.field>
                    </div>
                </x-k.pane>

                <x-k.pane :title="translate('when_the_money_comes')">
                    <div class="k-fields">
                        <x-k.field :label="translate('currency_of_the_settlement')" for="settled_currency" :error="$errors->first('settled_currency')" required><input class="form-control" type="text" id="settled_currency" name="settled_currency" maxlength="3" dir="ltr" value="{{ $said('settled_currency') }}" required></x-k.field>
                        <x-k.field :label="translate('how_often_it_settles')" for="cycle" :error="$errors->first('cycle')">
                            <select class="form-select" id="cycle" name="cycle"><option value="">{{ translate('nobody_said') }}</option>@foreach (Cycle::cases() as $cycle)<option value="{{ $cycle->value }}" @selected(($said('cycle')?->value ?? $said('cycle')) === $cycle->value)>{{ $cycle->inWords() }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('day_of_the_cycle')" for="cycle_day" :error="$errors->first('cycle_day')" :hint="translate('of_the_week_from_nought_for_sunday_or_of_the_month')"><input class="form-control" type="number" min="0" max="31" id="cycle_day" name="cycle_day" value="{{ $said('cycle_day') }}"></x-k.field>
                        <x-k.field :label="translate('the_day_ends_at')" for="cut_off" :error="$errors->first('cut_off')"><input class="form-control" type="time" id="cut_off" name="cut_off" value="{{ substr((string) $said('cut_off'), 0, 5) }}"></x-k.field>
                        <x-k.field :label="translate('time_zone_of_the_provider')" for="time_zone" :error="$errors->first('time_zone')" required>
                            <select class="form-select" id="time_zone" name="time_zone" dir="ltr" required>@foreach (timezone_identifiers_list() as $zone)<option value="{{ $zone }}" @selected($said('time_zone') === $zone)>{{ $zone }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('days_until_it_arrives')" for="days_to_arrive" :error="$errors->first('days_to_arrive')"><input class="form-control" type="number" min="0" max="120" id="days_to_arrive" name="days_to_arrive" value="{{ $said('days_to_arrive') }}"></x-k.field>
                        <x-k.field :label="translate('days_more_before_a_warning')" for="days_of_grace" :error="$errors->first('days_of_grace')"><input class="form-control" type="number" min="0" max="120" id="days_of_grace" name="days_of_grace" value="{{ $said('days_of_grace') }}"></x-k.field>
                        <x-k.field :label="translate('the_source_of_its_statements')" for="statement_source_id" :error="$errors->first('statement_source_id')" :hint="translate('its_number_in_the_list_of_statement_sources')"><input class="form-control" type="number" min="1" id="statement_source_id" name="statement_source_id" value="{{ $said('statement_source_id') }}"></x-k.field>
                    </div>
                </x-k.pane>

                <x-k.pane :title="translate('what_the_provider_keeps')" :note="translate('leave_open_what_nobody_knows_it_is_never_taken_for_nought')">
                    <ol class="k-settle__charges">
                        @foreach ($rows as $at => $charge)
                            @php $named = 'charges[' . $at . ']'; $steps = array_pad($charge['steps'] ?? [], $isDraft ? max(3, count($charge['steps'] ?? [])) : count($charge['steps'] ?? []), []); @endphp
                            <li>
                                <div class="k-fields">
                                    <x-k.field :label="translate('charged_for')" for="k-c{{ $at }}-for"><select class="form-select" id="k-c{{ $at }}-for" name="{{ $named }}[charged_for]"><option value="">{{ translate('no_charge_here') }}</option>@foreach (ChargedFor::cases() as $for)<option value="{{ $for->value }}" @selected(($charge['charged_for'] ?? '') === $for->value)>{{ $for->inWords() }}</option>@endforeach</select></x-k.field>
                                    <x-k.field :label="translate('how_it_is_counted')" for="k-c{{ $at }}-how"><select class="form-select" id="k-c{{ $at }}-how" name="{{ $named }}[method]">@foreach (ChargedHow::cases() as $how)<option value="{{ $how->value }}" @selected(($charge['method'] ?? '') === $how->value)>{{ $how->inWords() }}</option>@endforeach</select></x-k.field>
                                    @foreach (['percent' => translate('percent'), 'fixed' => translate('fixed_amount'), 'least' => translate('least_fee'), 'most' => translate('most_fee'), 'tax_percent' => translate('tax_on_the_fee_in_percent')] as $field => $label)
                                        <x-k.field :label="$label" for="k-c{{ $at }}-{{ $field }}" :error="$errors->first('charges.' . $at . '.' . $field)"><input class="form-control" type="number" step="any" min="0" dir="ltr" id="k-c{{ $at }}-{{ $field }}" name="{{ $named }}[{{ $field }}]" value="{{ $charge[$field] ?? '' }}"></x-k.field>
                                    @endforeach
                                    <x-k.field :label="translate('only_this_way_of_paying')" for="k-c{{ $at }}-way"><select class="form-select" id="k-c{{ $at }}-way" name="{{ $named }}[way]"><option value="">{{ translate('all') }}</option>@foreach (PaymentMethodKind::cases() as $way)<option value="{{ $way->value }}" @selected(($charge['way'] ?? '') === $way->value)>{{ translate('way_of_paying_' . $way->value) }}</option>@endforeach</select></x-k.field>
                                    <x-k.field :label="translate('only_this_bank_or_lender')" for="k-c{{ $at }}-programme" :error="$errors->first('charges.' . $at . '.programme')" :hint="translate('its_short_name_such_as_valu')"><input class="form-control" type="text" maxlength="40" dir="ltr" autocomplete="off" id="k-c{{ $at }}-programme" name="{{ $named }}[programme]" value="{{ $charge['programme'] ?? '' }}"></x-k.field>
                                    <x-k.field :label="translate('only_these_cards')" for="k-c{{ $at }}-origin"><select class="form-select" id="k-c{{ $at }}-origin" name="{{ $named }}[origin]"><option value="">{{ translate('all') }}</option>@foreach (Origin::cases() as $origin)<option value="{{ $origin->value }}" @selected(($charge['origin'] ?? '') === $origin->value)>{{ $origin->inWords() }}</option>@endforeach</select></x-k.field>
                                    <x-k.field :label="translate('does_this_fee_come_back_with_a_refund')" for="k-c{{ $at }}-back"><select class="form-select" id="k-c{{ $at }}-back" name="{{ $named }}[is_given_back]"><option value="">{{ translate('nobody_said') }}</option>@foreach (['1' => translate('yes'), '0' => translate('no')] as $value => $label)<option value="{{ $value }}" @selected(isset($charge['is_given_back']) && (string) (int) $charge['is_given_back'] === (string) $value)>{{ $label }}</option>@endforeach</select></x-k.field>
                                </div>
                                @if ($steps !== [])
                                    <details class="k-settle__explain" @if (($charge['method'] ?? '') === ChargedHow::Steps->value) open @endif>
                                        <summary>{{ translate('steps_by_the_amount') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                                        @foreach ($steps as $number => $step)
                                            <div class="k-fields">
                                                @foreach (['from' => translate('from_amount'), 'to' => translate('to_amount'), 'percent' => translate('percent')] as $field => $label)
                                                    <x-k.field :label="$label" for="k-c{{ $at }}-s{{ $number }}-{{ $field }}"><input class="form-control" type="number" step="any" min="0" dir="ltr" id="k-c{{ $at }}-s{{ $number }}-{{ $field }}" name="{{ $named }}[steps][{{ $number }}][{{ $field }}]" value="{{ $step[$field] ?? '' }}"></x-k.field>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                    @if ($isDraft)<p class="k-note">{{ translate('after_saving_there_is_room_for_two_more') }}</p>@endif
                </x-k.pane>

                <x-k.pane :title="translate('where_it_is_booked')" :note="translate('the_accountant_names_them_and_nothing_is_booked_from_here')">
                    <div class="k-fields">
                        <x-k.field :label="translate('currency_of_the_books')" for="books_currency" :error="$errors->first('books_currency')"><input class="form-control" type="text" id="books_currency" name="books_currency" maxlength="3" dir="ltr" value="{{ $said('books_currency') }}"></x-k.field>
                        @foreach (Book::cases() as $book)
                            <x-k.field :label="$book->inWords()" for="k-book-{{ $book->value }}"><input class="form-control" type="text" id="k-book-{{ $book->value }}" name="books[{{ $book->value }}]" maxlength="100" value="{{ old('books.' . $book->value, $profile->books[$book->value] ?? '') }}"></x-k.field>
                        @endforeach
                        <x-k.field :label="translate('branch')" for="branch"><input class="form-control" type="text" id="branch" name="branch" maxlength="100" value="{{ $said('branch') }}"></x-k.field>
                        <x-k.field :label="translate('cost_centre')" for="cost_centre"><input class="form-control" type="text" id="cost_centre" name="cost_centre" maxlength="100" value="{{ $said('cost_centre') }}"></x-k.field>
                        <x-k.field :label="translate('number_of_the_contract')" for="contract_reference"><input class="form-control" type="text" id="contract_reference" name="contract_reference" maxlength="150" value="{{ $said('contract_reference') }}"></x-k.field>
                        <x-k.field :label="translate('a_difference_up_to_this_is_rounding')" for="tolerance" :error="$errors->first('tolerance')" :hint="translate('in_the_currency_of_the_settlement')"><input class="form-control" type="number" step="0.001" min="0" id="tolerance" name="tolerance" dir="ltr" value="{{ old('tolerance', $profile->settled_currency ? ($profile->tolerances[$profile->settled_currency] ?? '') : '') }}"></x-k.field>
                    </div>
                </x-k.pane>
                @if ($isDraft)<button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>@endif
            </fieldset>
        </form>
    </div>
@endsection
