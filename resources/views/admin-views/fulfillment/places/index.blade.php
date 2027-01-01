@extends('layouts.admin.app')

@section('title', translate('addresses_and_shipping_matching'))

@section('content')
    @php
        $here = static fn (string $to, array $with = []): string => route('admin.fulfillment-providers.places.index', ['tab' => $to] + array_filter(['scope' => $scope?->id] + $with, static fn ($value): bool => $value !== null && $value !== ''));
        $carrierName = static fn (string $code): string => (string) config("fulfillment.providers.{$code}.label", $code);
        $nameOfScope = static fn ($one): string => sideBySide([$carrierName($one->carrier), in_array($one->account?->name, [$one->carrier, $carrierName($one->carrier)], true) ? null : $one->account?->name, $one->country, $one->service]);
        $nameOfEnvironment = static fn (string $environment): string => translate($environment === 'live' ? 'places_environment_live' : 'places_environment_test');
        $needsAScope = ! in_array($tab, ['carriers', 'simulation', 'log'], true);
    @endphp
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('addresses_and_shipping_matching')" :subtitle="translate('places_centre_subtitle')" :back="route('admin.fulfillment-providers.index')" :back-label="translate('Fulfillment_Providers')" />

        <x-k.way class="k-lane" :label="translate('pages_of_this_section')">
            @foreach (['admin.geography.directory.index' => 'places_tab_directory', 'admin.geography.import.index' => 'places_tab_import'] as $pageOfTheDirectory => $itsName)
                @if (Route::has($pageOfTheDirectory))<x-k.way-to :href="route($pageOfTheDirectory)">{{ translate($itsName) }}</x-k.way-to>@endif
            @endforeach
            @foreach (['carriers', 'matching', 'questions', 'orders', 'simulation', 'log'] as $one)
                <x-k.way-to :href="$here($one)" :open="$tab === $one">{{ translate('places_tab_' . $one) }}@if ($one === 'questions' && $openQuestions > 0) <span class="k-num">{{ $openQuestions }}</span>@endif</x-k.way-to>
            @endforeach
        </x-k.way>

        @if ($needsAScope && $scope !== null)
            <form method="GET" action="{{ $here($tab, ['scope' => null]) }}" class="k-trees__scope">
                <label for="places-scope">{{ translate('places_this_counts_for') }}</label>
                <select class="form-control" id="places-scope" name="scope">
                    @foreach ($scopes->where('is_on', true) as $one)
                        <option value="{{ $one->id }}" @selected($one->id === $scope->id)>{{ sideBySide([$nameOfScope($one), $nameOfEnvironment($one->environment)]) }}</option>
                    @endforeach
                </select>
                <button class="k-btn k-btn--secondary" type="submit">{{ translate('show') }}</button>
            </form>
        @endif

        @if ($needsAScope && $scope === null)
            <x-k.empty scene="rings_link" :title="translate('places_no_carrier_is_worked_with')" :text="translate('places_no_carrier_is_worked_with_help')">
                <x-slot:action><x-k.button icon="link" :href="$here('carriers')">{{ translate('places_choose_a_carrier') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @else
            @include('admin-views.fulfillment.places._' . $tab)
        @endif
    </div>
@endsection
