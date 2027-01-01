@extends('layouts.admin.app')

@section('title', translate($rule === null ? 'write_a_rule' : 'change_a_rule'))

@php
    use App\Enums\Fulfillment\HowTheOwnerRanks;
    use App\Enums\Fulfillment\ParcelJob;

    $kind = $rule['kind'] ?? 'assign';
    $companies = ($rule['companies'] ?? []) ?: [null];
@endphp

@section('content')
    <x-k.area name="dispatch" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate($rule === null ? 'write_a_rule' : 'change_a_rule')" :subtitle="$rule['title'] ?? null" :back="route('admin.fulfillment-providers.who-ships.rules')" :back-label="translate('rules_of_shipping')" />

        <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.rules.read', $id) }}" class="k-pane k-sheet k-writes-a-rule" data-k-rule>
            @csrf
            <x-k.part :title="translate('the_rule')">
                <x-k.line :label="translate('name_of_the_rule')" for="title" required><input class="form-control" id="title" name="title" maxlength="120" required value="{{ $rule['title'] ?? '' }}"></x-k.line>
                <x-k.line :label="translate('what_it_does_with_a_parcel')" for="k-kind">
                    <div class="k-segments" data-k-segments id="k-kind">@foreach (['assign', 'ban'] as $one)<label><input type="radio" name="kind" value="{{ $one }}" @checked($kind === $one)>{{ translate('rule_kind_' . $one) }}</label>@endforeach</div>
                </x-k.line>
                <x-k.line :label="translate('of_which_parcels')" for="k-jobs">
                    <div class="k-ticks" id="k-jobs">@foreach (ParcelJob::cases() as $job)<label><input class="form-check-input" type="checkbox" name="jobs[]" value="{{ $job->value }}" @checked(in_array($job->value, $rule['jobs'] ?? ['deliver'], true))> {{ translate($job->labelKey()) }}</label>@endforeach</div>
                </x-k.line>
                <x-k.line :label="translate('priority_of_the_rule')" for="priority" :hint="translate('the_smaller_the_sooner')" kind="middle" data-k-of-kind="assign"><input class="form-control" type="number" min="0" max="9999" id="priority" name="priority" value="{{ $rule['priority'] ?? 100 }}"></x-k.line>
                <x-k.line :label="translate('the_rule_is_on')" for="on" kind="switch"><label class="switcher"><input class="switcher_input" type="checkbox" id="on" name="on" value="1" @checked($rule['on'] ?? true)><span class="switcher_control"></span></label></x-k.line>
            </x-k.part>

            @foreach ($facts as $group => $ofTheGroup)
                <x-k.part :title="translate('facts_of_' . $group)" class="k-facts-of-a-rule">
                    <div data-k-asks>
                        @foreach ($ofTheGroup as $fact)
                            @include('admin-views.fulfillment.who-ships._ask', ['said' => $rule['conditions'][$fact->value] ?? null, 'names' => $names[$fact->value] ?? []])
                        @endforeach
                        <p class="k-adds"><span>{{ translate('add_a_condition') }}</span>@foreach ($ofTheGroup as $fact)<button type="button" data-k-adds="{{ $fact->value }}" @if (isset($rule['conditions'][$fact->value])) hidden @endif @disabled(!$fact->isRecorded())>{{ translate($fact->labelKey()) }}</button>@endforeach</p>
                        @if (($unrecorded = collect($ofTheGroup)->reject(static fn ($fact): bool => $fact->isRecorded()))->isNotEmpty())
                            <p class="k-adds__not-yet">{{ sideBySide($unrecorded->map(static fn ($fact): string => translate($fact->labelKey()))->all()) }}: {{ translate('the_shop_does_not_record_this_yet') }}</p>
                        @endif
                    </div>
                </x-k.part>
            @endforeach

            <div data-k-of-kind="assign">
                <x-k.part :title="translate('who_ships_them')" :lead="translate('the_first_that_may_is_taken')">
                    <ol class="k-haulers" data-k-haulers>@foreach ($companies as $one)@include('admin-views.fulfillment.who-ships._company', ['at' => $loop->index])@endforeach</ol>
                    <x-k.button variant="secondary" size="sm" icon="plus" data-k-hauler-more>{{ translate('add_a_company') }}</x-k.button>
                    <x-k.line :label="translate('when_several_may')" for="ranks" kind="middle"><select class="form-select" id="ranks" name="ranks">@foreach (HowTheOwnerRanks::cases() as $how)<option value="{{ $how->value }}" @selected(($rule['ranks'] ?? '') === $how->value)>{{ translate($how->labelKey()) }}</option>@endforeach</select></x-k.line>
                </x-k.part>
            </div>
            <div data-k-of-kind="ban">
                <x-k.part :title="translate('who_may_not_ship_them')" :lead="translate('nobody_ticked_means_everybody')">
                    <div class="k-ticks">@foreach ($accounts as $value => $label)@if (str_ends_with($value, '|'))<label><input class="form-check-input" type="checkbox" name="banned[]" value="{{ rtrim($value, '|') }}" @checked(in_array(rtrim($value, '|'), $rule['banned'] ?? [], true))> {{ $label }}</label>@endif @endforeach</div>
                    <x-k.line :label="translate('roles_that_may_pass_it')" for="k-excepted" :hint="translate('for_one_parcel_by_hand')">
                        <div class="k-ticks" id="k-excepted">@forelse ($roles as $role => $label)<label><input class="form-check-input" type="checkbox" name="excepted_by[]" value="{{ $role }}" @checked(in_array((int) $role, $rule['excepted_by'] ?? [], true))> {{ $label }}</label>@empty<span class="k-note">{{ translate('no_role_is_made_yet') }}</span>@endforelse</div>
                    </x-k.line>
                </x-k.part>
            </div>

            <x-k.save><x-k.button variant="primary" type="submit">{{ translate('read_it_before_saving') }}</x-k.button></x-k.save>
        </form>
    </div>
@endsection
