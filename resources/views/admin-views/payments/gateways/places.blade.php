{{-- The line the ways to pay stand in, in one market. It is dragged or numbered; a rule for one currency or one channel says more than the one for the market. --}}
@extends('layouts.admin.app')

@section('title', translate('order_of_the_ways_to_pay'))

@section('content')
    <x-k.area name="payments" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('order_of_the_ways_to_pay')" />
        @include('admin-views.payments.gateways._head', ['current' => 'places'])

        @unless ($isOneMarket)
            <nav class="k-pay-markets" aria-label="{{ translate('market') }}">
                @foreach ($markets as $one)<a href="{{ route('admin.payments.gateways.places', ['market' => $one->key]) }}" @if ($one->key === $market->key) aria-current="page" @endif><x-k.flag :market="$one->key" :size="28" />{{ $one->name }}</a>@endforeach
            </nav>
        @endunless

        <form action="{{ route('admin.payments.gateways.places') }}" method="get" class="k-pay-ask k-pay-ask--narrow">
            <input type="hidden" name="market" value="{{ $market->key }}">
            <x-k.field :label="translate('for_which_channel')" for="order-channel"><select class="form-select" id="order-channel" name="channel"><option value="">{{ translate('every_channel') }}</option>@foreach (\App\Enums\Payments\PaymentChannel::cases() as $one)<option value="{{ $one->value }}" @selected($channel === $one->value)>{{ \App\Services\Payments\Panel\WordsOfPaying::channel($one->value) }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('for_which_currency')" for="order-currency"><select class="form-select" id="order-currency" name="currency"><option value="">{{ translate('every_currency') }}</option><option @selected($currency === $market->currency)>{{ $market->currency }}</option></select></x-k.field>
            <x-k.button type="submit">{{ translate('show') }}</x-k.button>
        </form>

        @if ($places === [])
            <x-k.empty scene="rings_apart" :title="translate('no_way_to_pay_in_this_market_yet')" :text="translate('tie_an_account_to_it_first')"><x-slot:action><x-k.button :href="route('admin.payments.gateways.index')">{{ translate('payment_gateways') }}</x-k.button></x-slot:action></x-k.empty>
        @else
            <form action="{{ route('admin.payments.gateways.places.save') }}" method="post" class="k-pane k-sheet" data-k-save-bar>
                @csrf
                <input type="hidden" name="market" value="{{ $market->key }}">
                <input type="hidden" name="currency" value="{{ $currency }}">
                <input type="hidden" name="channel" value="{{ $channel }}">
                <x-k.part :title="$market->name" :lead="translate('drag_a_way_or_write_its_number_the_smaller_comes_first')">
                    <ol class="k-line-up" data-k-line-up>
                        @foreach ($places as $place)
                            @php($description = $overview->describe(key: $place->gateway))
                            @php($name = \App\Services\Payments\NameOfAGateway::shown(key: $place->gateway))
                            <li @class(['is-hidden' => !$place->isOn])>
                                <span class="k-line-up__grip" data-k-grip aria-hidden="true"><i></i></span>
                                <label class="k-line-up__place"><span class="visually-hidden">{{ translate('place') }}: {{ $name }}</span><input class="form-control k-num" type="number" min="1" max="99" name="rows[{{ $place->gateway }}][position]" value="{{ $place->position }}" data-k-place></label>
                                @if ($description) @include('admin-views.payments.gateways._logo', ['gateway' => $description, 'name' => $name]) @endif
                                <div class="k-line-up__who">
                                    <b><bdi>{{ $name }}</bdi></b>
                                    @unless ($counts[$place->gateway])<small>{{ translate('its_old_settings_decide_its_place_here') }}</small>@endunless
                                    @if ($place->positionFrom)<small>{{ translate('its_place_comes_from') }}: {{ sideBySide($words->choice(...$place->positionFrom)) }}</small>@endif
                                    @if ($place->hiddenBy)<small class="is-bad">{{ translate('hidden_by') }}: {{ sideBySide($words->choice(...$place->hiddenBy)) }}</small>@endif
                                    @foreach ($place->narrower as $narrower)
                                        <small class="k-line-up__narrower">{{ sideBySide(array_slice($words->choice($narrower['market'], $narrower['currency'], $narrower['channel']), 1)) }}: @if ($narrower['on'] === false){{ translate('hidden') }}@else<b class="k-num">{{ $narrower['position'] ?? '–' }}</b>@endif — {{ translate('this_rule_says_more_and_wins') }}</small>
                                    @endforeach
                                </div>
                                <label class="k-line-up__shown"><span class="visually-hidden">{{ translate('shown') }}: {{ $name }}</span>
                                    <select class="form-select" name="rows[{{ $place->gateway }}][on]"><option value="">{{ translate('shown') }}</option><option value="0" @selected(($place->own['on'] ?? null) === false)>{{ translate('hidden') }}</option></select>
                                </label>
                                <label class="k-line-up__first"><input class="form-check-input" type="radio" name="default" value="{{ $place->gateway }}" @checked($place->isDefault)><span>{{ translate('chosen_beforehand') }}</span></label>
                            </li>
                        @endforeach
                    </ol>
                    <label class="k-line-up__nobody"><input class="form-check-input" type="radio" name="default" value="" @checked(!collect($places)->contains('isDefault', true))><span>{{ translate('nothing_is_chosen_beforehand') }}</span></label>
                </x-k.part>
                @include('admin-views.payments.gateways._keep')
            </form>
        @endif
        @includeWhen($ways !== [], 'admin-views.payments.gateways._ways-in-order')
    </div>
@endsection
