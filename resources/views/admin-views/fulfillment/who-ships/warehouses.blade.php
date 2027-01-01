@extends('layouts.admin.app')

@section('title', translate('order_from_several_places'))

@php
    use App\Enums\Fulfillment\DeliveryShare;
    use App\Enums\Fulfillment\WarehouseChoice;
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\NameOfACountry;
    use App\Services\Storefront\ProductCountry;

    $mayChoose = app(LogisticsRights::class)->may(right: LogisticsRight::ApprovePolicy);
    $now = $chosen[$market];
    $picked = old('choice', $now->value);
@endphp

@section('content')
    <x-k.area name="dispatch" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('order_from_several_places')" :subtitle="translate('order_from_several_places_subtitle')" :back="route('admin.fulfillment-providers.who-ships.rules')" :back-label="translate('rules_of_shipping')" />

        <section class="k-pane k-night k-stage k-depots">
            <h2>{{ ProductCountry::label(country: $market) }}</h2>
            <p>{{ translate($now->labelKey()) }}</p>
            @if (count($chosen) > 1)<ul>@foreach ($chosen as $one => $choice)<li><a href="{{ route('admin.fulfillment-providers.who-ships.warehouses', ['market' => $one]) }}" @if ($one === $market) aria-current="page" @endif><b>{{ ProductCountry::label(country: $one) }}</b><span>{{ translate($choice->labelKey()) }}</span></a></li>@endforeach</ul>@endif
        </section>

        <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.warehouses.choose', $market) }}" class="k-pane k-depots__choice">@csrf
            <fieldset @disabled(!$mayChoose)>
                <legend>{{ translate('which_warehouse_sends_first') }}</legend>
                @foreach (WarehouseChoice::cases() as $choice)
                    <label class="k-depots__one"><input class="form-check-input" type="radio" name="choice" value="{{ $choice->value }}" @checked($picked === $choice->value)><span><b>{{ translate($choice->labelKey()) }}</b><small>{{ translate($choice->labelKey() . '_help') }}</small></span></label>
                @endforeach
                <div class="k-depots__order">
                    @if ($warehouses->isEmpty())
                        <p>{{ translate('there_is_no_warehouse_yet') }}</p>
                    @else
                        <p>{{ translate('number_the_warehouses_one_goes_first') }}</p>
                        <ul>
                            @foreach ($warehouses as $warehouse)
                                <li><label for="k-rank-{{ $warehouse->id }}"><b>{{ $warehouse->name }}</b>@if ($warehouse->country_code)<small>{{ NameOfACountry::of($warehouse->country_code) }}</small>@endif</label><input class="form-control" type="number" min="1" max="500" id="k-rank-{{ $warehouse->id }}" name="rank[{{ $warehouse->id }}]" value="{{ old('rank.' . $warehouse->id, $ranks[$warehouse->id] ?? '') }}">@error('rank.' . $warehouse->id)<p class="k-field__error" role="alert">{{ $message }}</p>@enderror</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <p class="k-note">{{ translate('orders_keep_the_warehouse_they_were_given') }}</p>
                @if ($mayChoose)<x-k.step-up id="k-depots-sure" action="integration_switch" /><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button>@endif
            </fieldset>
        </form>

        <form method="POST" action="{{ route('admin.fulfillment-providers.who-ships.warehouses.share', $market) }}" class="k-pane k-depots__choice">@csrf
            <fieldset @disabled(!$mayChoose)>
                <legend>{{ translate('how_one_delivery_price_is_shared') }}</legend>
                <p class="k-note">{{ translate('how_one_delivery_price_is_shared_help') }}</p>
                @foreach (DeliveryShare::cases() as $way)
                    <label class="k-depots__one"><input class="form-check-input" type="radio" name="share" value="{{ $way->value }}" @checked(old('share', $share->value) === $way->value)><span><b>{{ translate($way->labelKey()) }}</b><small>{{ translate($way->labelKey() . '_help') }}</small></span></label>
                @endforeach
                @if ($mayChoose)<x-k.step-up id="k-share-sure" action="integration_switch" /><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button>@endif
            </fieldset>
        </form>
    </div>
@endsection
