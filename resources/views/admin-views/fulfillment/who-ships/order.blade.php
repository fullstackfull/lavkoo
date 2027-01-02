@extends('layouts.admin.app')

@section('title', translate('who_ships_this_order'))

@php
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;

    $mayBook = app(LogisticsRights::class)->may(right: LogisticsRight::Book);
@endphp

@section('content')
    <x-k.area name="dispatch" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('who_ships_this_order')" :subtitle="translate('one_parcel_for_each_place_of_the_goods')" :back="route('admin.orders.details', $order)" :back-label="translate('order') . ' ' . $order">
            @if ($isOn && $mayBook && $parcels->isNotEmpty())
                <x-slot:actions><form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.orders.ask', $order) }}">@csrf<x-k.button variant="secondary" type="submit">{{ translate('ask_the_rules_again') }}</x-k.button></form></x-slot:actions>
            @endif
        </x-k.page-header>

        @if (!$isOn)
            <x-k.empty icon="truck" :title="translate('the_rules_are_switched_off')" :text="translate('every_parcel_goes_as_it_always_went')" />
        @elseif ($parcels->isEmpty())
            <x-k.empty icon="truck" :title="translate('nobody_was_asked_about_this_order_yet')" :text="translate('it_was_placed_before_the_rules_or_has_nothing_to_ship')">
                @if ($mayBook)<form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.orders.ask', $order) }}">@csrf<x-k.button variant="primary" type="submit">{{ translate('ask_the_rules') }}</x-k.button></form>@endif
            </x-k.empty>
        @endif
        @foreach ($parcels as $one)
            @php $answer = $one['answer']; @endphp
            <section class="k-pane k-handing" aria-labelledby="k-parcel-{{ $loop->iteration }}">
                <div>
                    <h2 id="k-parcel-{{ $loop->iteration }}">{{ $answer->isChosen() ? $answer->chosen->name : translate($answer->outcome->labelKey()) }}</h2>
                    <p>{{ match (true) { $one['isBooked'] => translate('it_is_booked_and_stays_with_its_company'), $one['by'] !== null => strtr(translate('chosen_by_hand_by'), [':name' => $one['by']]), $answer->chosen?->ruleTitle !== null => translate('by_the_rule') . ': ' . $answer->chosen->ruleTitle, default => '' } }}</p>
                    @unless ($answer->isChosen())
                        @foreach ($answer->reasons as $reason)<p class="k-held"><x-k.icon name="alert" :size="18" /><span>{{ $reason->text() }} {{ $reason->repair() }}</span></p>@endforeach
                    @endunless
                    @if ($one['whyThisWarehouse'])<p>{{ sideBySide(array_filter([$one['whyThisWarehouse']->text(), $one['whyThisWarehouse']->repair()])) }}</p>@endif
                    @if ($one['shipment'])<x-k.button variant="link" :href="route('admin.fulfillment-providers.fulfillments.show', $one['shipment'])">{{ translate('view_shipment_details') }}</x-k.button>@endif
                </div>
                <ul>@foreach ($one['goods'] as $line)<li><span dir="auto">{{ $line['name'] }}</span> <bdi class="k-num" dir="ltr">× {{ $line['units'] }}</bdi></li>@endforeach</ul>
                @if ($mayBook && !$one['isBooked'])
                    <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.orders.choose', $order) }}">
                        @csrf
                        <input type="hidden" name="parcel" value="{{ $one['parcel'] }}">
                        <x-k.field :label="translate('who_ships_this_parcel')" :for="'k-company-' . $loop->iteration">
                            <select class="form-select" id="k-company-{{ $loop->iteration }}" name="company"><option value="">{{ translate('nobody_the_rules_choose') }}</option>@foreach ($accounts as $value => $label)<option value="{{ $value }}" @selected($one['chosen'] === $value)>{{ $label }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button>
                    </form>
                    @if ($one['takes'] !== [])
                        <details @if ($errors->hasAny($one['takes'])) open @endif><summary>{{ translate('make_its_shipment_and_tell_the_company_about_it') }}</summary>
                            <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.orders.make', $order) }}">
                                @csrf
                                <input type="hidden" name="parcel" value="{{ $one['parcel'] }}">
                                <p class="k-note">{{ translate('it_waits_until_it_is_released') }}</p>
                                <div class="k-fields">@include('admin-views.fulfillment.partials._wishes', ['said' => array_fill_keys($one['takes'], null), 'id' => 'k-wish-' . $loop->iteration])</div>
                                <x-k.button variant="secondary" type="submit">{{ translate('make_the_shipment') }}</x-k.button>
                            </form></details>
                    @endif
                @endif
                @if ($money = $prices->get($one['parcel']))@include('admin-views.fulfillment.who-ships._three-prices', ['money' => $money])@endif
                @if ($answer->leftOut !== [])
                    <details><summary>{{ translate('who_was_left_out_and_why') }}</summary>
                        <ul>@foreach ($answer->leftOut as $out)<li><b>{{ $out->name }}</b> @foreach ($out->reasons as $reason){{ $reason->text() }} @endforeach</li>@endforeach</ul></details>
                @endif
            </section>
        @endforeach
    </div>
@endsection
