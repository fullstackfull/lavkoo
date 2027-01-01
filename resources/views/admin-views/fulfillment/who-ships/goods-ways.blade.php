@php
    use App\Services\Fulfillment\Centre\LogisticsRight;
    use App\Services\Fulfillment\Centre\LogisticsRights;
    use App\Services\Fulfillment\Centre\MarketOfAnAccount;

    $mayChange = app(LogisticsRights::class)->may(right: LogisticsRight::Accounts, country: MarketOfAnAccount::of($standing));
    $at = [$standing->account->provider, $standing->account->id];
    $to = static fn (string $step, array $more = []): string => route('admin.fulfillment-providers.who-ships.goods' . $step, [...$at, ...$more]);
@endphp
@extends('layouts.admin.app')

@section('title', translate('how_they_come_into_the_shop'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid k-by-hand">
        @include('admin-views.fulfillment.who-ships._head', ['open' => 'goods'])

        <p class="k-ways__back"><a class="k-link" href="{{ $to('') }}">{{ translate('back_to_its_goods') }}</a></p>
        <form method="POST" action="{{ $to('.ways.save') }}" class="k-pane">@csrf
            <fieldset @disabled(!$mayChange)>
                <legend class="visually-hidden">{{ translate('how_they_come_into_the_shop') }}</legend>
                @include('admin-views.fulfillment.partials._m5azn-import-fields')
            </fieldset>
            @if ($mayChange)
                <x-k.step-up id="k-ways" />
                <x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button>
            @endif
        </form>

        @if ($mayChange)
            <section id="field-maps" class="k-ways__maps">
                <h2 class="k-title">{{ translate('field_maps') }}</h2>
                <p class="k-rounds__quiet">{{ translate('field_maps_help') }}</p>
                @foreach ($maps as $capability => $map)
                    @include('admin-views.fulfillment.partials._field-map', ['saveAt' => $to('.maps.save', [$capability]), 'sampleAt' => $to('.maps.sample', [$capability])])
                @endforeach
            </section>
        @endif
    </div>
@endsection
