@extends('layouts.admin.app')

@use('App\Enums\Address\AddressAbility')
@use('App\Models\AddressPlaceProposal')
@use('App\Services\Geography\Address\AddressAbilities')

@section('title', translate('address_abilities_title'))

@section('content')
    @php
        $tones = [AddressPlaceProposal::WAITING => 'warning', AddressPlaceProposal::ADDED => 'success', AddressPlaceProposal::REFUSED => 'neutral'];
        $restsOnTheForm = [AddressAbility::PlacesForm, AddressAbility::MissingPlaces];
        $here = static fn (string $of): string => route('admin.address-system.abilities.index', ['status' => $of]);
    @endphp
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('address_abilities_title')" :subtitle="translate('address_abilities_subtitle')" />
        @include('admin-views.address.partials._tabs', ['active' => 'abilities'])

        <form method="POST" action="{{ route('admin.address-system.abilities.update') }}" id="address-abilities">@csrf
            <x-k.part :title="translate('address_abilities_switches')" :lead="translate('address_abilities_switches_lead')">
                @foreach ($abilities as $ability)
                    <x-k.line :label="translate($ability->value)" :for="$ability->value" kind="switch" :hint="translate($ability->value . '_help')">
                        @if (AddressAbilities::chosen($ability) && in_array($ability, $restsOnTheForm, true) && !AddressAbilities::isOn($ability))
                            <x-slot:ask><div class="k-row"><x-k.badge tone="warning">{{ translate($formMayBeOn ? 'address_ability_waits_for_the_form' : 'address_ability_waits_for_the_mode') }}</x-k.badge></div></x-slot:ask>
                        @endif
                        <input type="hidden" name="{{ $ability->value }}" value="0">
                        <label class="switcher" for="{{ $ability->value }}">
                            <input class="switcher_input" type="checkbox" id="{{ $ability->value }}" name="{{ $ability->value }}" value="1" @checked(AddressAbilities::chosen($ability))>
                            <span class="switcher_control"></span>
                        </label>
                    </x-k.line>
                @endforeach
            </x-k.part>
            <x-k.save form="address-abilities"><x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button></x-k.save>
        </form>

        <x-k.part :title="translate('address_missing_places_title')" :lead="translate('address_missing_places_lead')">
            <x-k.tabs :items="array_map(static fn (string $of): array => ['label' => translate('address_missing_place_' . $of), 'href' => $here($of), 'count' => number_format($counts[$of] ?? 0), 'active' => $status === $of], AddressPlaceProposal::STATUSES)" />
            @if ($proposals->isEmpty())
                <x-k.empty scene="pin" :title="translate('address_no_missing_place_here')" :text="translate('address_no_missing_place_here_help')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead>
                            <tr>
                                <th>{{ translate('address_name_of_the_missing_area') }}</th>
                                <th>{{ translate('address_it_lies_in') }}</th>
                                <th class="k-table__num">{{ translate('address_times_named') }}</th>
                                <th>{{ translate('status') }}</th>
                                <th>{{ translate('action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($proposals as $proposal)
                                <tr>
                                    <td class="k-cell--grows"><b dir="auto">{{ $proposal->name }}</b></td>
                                    <td><bdi>{{ $proposal->parent_name ?? '—' }}</bdi> <span class="k-note" dir="ltr">{{ $proposal->country_code }}</span></td>
                                    <td class="k-table__num"><span class="k-num">{{ number_format($proposal->times) }}</span></td>
                                    <td><x-k.badge :tone="$tones[$proposal->status] ?? 'neutral'">{{ translate('address_missing_place_' . $proposal->status) }}</x-k.badge></td>
                                    <td>
                                        <form class="k-row" method="POST" action="{{ route('admin.address-system.missing-places.decide', ['proposal' => $proposal->id]) }}">@csrf
                                            @foreach (AddressPlaceProposal::STATUSES as $to)
                                                @if ($to !== $proposal->status)
                                                    <x-k.button size="sm" type="submit" name="status" :value="$to">{{ translate('address_missing_place_say_' . $to) }}</x-k.button>
                                                @endif
                                            @endforeach
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $proposals->links() }}
            @endif
        </x-k.part>
    </div>
@endsection
