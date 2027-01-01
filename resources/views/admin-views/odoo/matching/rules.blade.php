@extends('layouts.admin.app')

@section('title', translate('odoo_matching_rules'))

@section('content')
    <x-k.area name="matching" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_matching_rules')" :subtitle="$scope === null ? null : $companies[$scope->id] ?? null" />
        @include('admin-views.odoo.matching._way')

        @if ($scope === null)
            @include('admin-views.odoo.matching._nobody')
        @else
            <div class="k-match-file">
                <div>
                    <form method="post" action="{{ route('admin.accounting.odoo.matching.switches', $scope->id) }}" class="k-sheet" id="matching-switches">
                        @csrf
                        <x-k.part :title="translate('odoo_matching_switches')" :lead="translate('odoo_matching_switches_help')">
                            @foreach ($switches as $switch => $isSet)
                                <x-k.line :label="\App\Services\Odoo\Matching\MatchingWords::of(group: 'switch', code: $switch)" :hint="\App\Services\Odoo\Matching\MatchingWords::of(group: 'switch', code: $switch . '_help')" :for="'switch-' . $switch" kind="switch">
                                    <label class="switcher"><input class="switcher_input" type="checkbox" id="switch-{{ $switch }}" name="{{ $switch }}" value="1" @checked($isSet)><span class="switcher_control"></span></label>
                                </x-k.line>
                            @endforeach
                        </x-k.part>
                        <x-k.save form="matching-switches"><x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button></x-k.save>
                    </form>

                    <section class="k-part" aria-labelledby="k-limits">
                        <header class="k-part__head"><h2 class="k-part__title" id="k-limits">{{ translate('odoo_matching_limits') }}</h2><p class="k-part__lead">{{ translate('odoo_matching_limits_help') }}</p></header>
                        @if ($limits->isEmpty())<p class="k-note">{{ translate('no_rounding_is_allowed_yet') }}</p>@endif
                        <ul class="k-match-kinds">
                            @foreach ($limits as $limit)
                                <li><span>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $limit->kind) }}<small dir="auto">{{ $limit->why }}</small></span><b>@include('admin-views.odoo.matching._amount', ['amount' => $limit->amount, 'currency' => $limit->currency])</b></li>
                            @endforeach
                        </ul>
                        @if ($kinds !== [])
                            <form method="post" action="{{ route('admin.accounting.odoo.matching.limit', $scope->id) }}" class="k-match-ask">
                                @csrf
                                <div class="k-fields">
                                    <x-k.field :label="translate('odoo_matching_kind')" for="limit-kind" required><select class="form-control" id="limit-kind" name="kind" required>@foreach ($kinds as $kind)<option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $kind) }}</option>@endforeach</select></x-k.field>
                                    <x-k.field :label="translate('Currency')" for="limit-currency" required><input class="form-control" dir="ltr" id="limit-currency" name="currency" pattern="[A-Z]{3}" maxlength="3" required value="{{ old('currency', $currency) }}"></x-k.field>
                                    <x-k.field :label="translate('odoo_matching_at_most')" for="limit-amount" required><input class="form-control" dir="ltr" inputmode="decimal" id="limit-amount" name="amount" required value="{{ old('amount') }}"></x-k.field>
                                </div>
                                <x-k.field :label="translate('odoo_matching_why')" for="limit-why" required><textarea class="form-control" id="limit-why" name="why" rows="2" minlength="5" maxlength="1000" required>{{ old('why') }}</textarea></x-k.field>
                                <x-k.button type="submit" variant="primary">{{ translate('odoo_matching_ask_a_second_person') }}</x-k.button>
                            </form>
                        @endif
                    </section>
                    @if ($steps->isNotEmpty())
                        <section class="k-part" aria-labelledby="k-steps"><header class="k-part__head"><h2 class="k-part__title" id="k-steps">{{ translate('odoo_matching_what_happened') }}</h2></header>@include('admin-views.odoo.matching._steps')</section>
                    @endif
                </div>
                <aside class="k-match-side">
                    <h2 class="k-title">{{ translate('odoo_matching_waits_for_a_second_person') }}</h2>
                    @forelse ($waiting as $proposal)
                        @include('admin-views.odoo.matching._proposal')
                    @empty
                        <p class="k-note">{{ translate('odoo_matching_nothing_waits') }}</p>
                    @endforelse
                </aside>
            </div>
        @endif
    </div>
@endsection
