@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
@extends('layouts.admin.app')

@section('title', translate('cross_border_route_rates'))

@section('content')
@if (!StorefrontResolver::fromConfig()->isEnabled())
    <x-k.area name="delivery" />
    @include('admin-views.shipping._between-countries-is-off', ['title' => translate('cross_border_route_rates')])
@else
    @php
        $nameOf = fn (string $country): string => StorefrontChoice::nameOf(country: $country);
        $isWeight = fn (string $figure): bool => in_array($figure, ['min_weight', 'max_weight'], true);
        $range = fn (string|float $from, string|float|null $to): string => $to === null ? strtr(translate('a_figure_and_above'), [':from' => $from]) : strtr(translate('one_figure_to_another'), [':from' => $from, ':to' => $to]);
        $arrivesIn = old('destination') ?? collect($destinations)->first(fn (string $country): bool => $country !== ($sources[0] ?? null));
        $parts = ['a_parcel_that_weighs' => ['min_weight', 'max_weight'], 'in_an_order_worth' => ['min_order_value', 'max_order_value'], 'pays' => ['base_cost', 'per_kg_cost', 'free_over']];
    @endphp
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('cross_border_route_rates')" :subtitle="translate('cross_border_route_rates_subtitle')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('price_a_route') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        @if (!$ready)
            <x-k.word tone="warning">{{ translate('the_route_rate_table_has_not_been_created_yet') }}</x-k.word>
        @endif

        @if (!$charging)
            <x-k.word>{{ translate('route_rates_are_saved_but_not_charged_yet_every_basket_pays_what_it_pays_today') }}</x-k.word>
        @endif

        @if ($errors->any())
            <x-k.word tone="danger">
                @foreach ($errors->all() as $refusal)
                    <p>{{ $refusal }}</p>
                @endforeach
            </x-k.word>
        @endif

        @if (session('success'))
            <x-k.word tone="good">{{ session('success') }}</x-k.word>
        @endif

        <x-k.maker :open="$errors->any()">
            <form action="{{ route('admin.shipping.route-rates.record') }}" method="POST" class="k-pane k-sheet k-tariff__new" data-k-bench data-k-route-price>
                @csrf
                <x-k.part :title="translate('price_a_route')" :lead="translate('a_route_with_no_rate_is_charged_the_shipping_method_s_own_cost')">
                    <div class="k-tariff__ends">
                        <x-k.field :label="translate('ships_from')" for="source" required>
                            <select class="form-select" id="source" name="source" required>
                                @foreach ($sources as $source)
                                    <option value="{{ $source }}" @selected(old('source') === $source)>{{ $nameOf($source) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                        <span class="k-tariff__between" aria-hidden="true"><x-k.scene name="van" :height="56" /></span>
                        <x-k.field :label="translate('ships_to')" for="destination" :hint="translate('the_figures_are_typed_in_the_money_of_the_market_the_parcel_arrives_in') . ($namesOtherCountries ? '. ' . translate('a_country_without_a_shop_is_priced_in_the_money_of_the_shop_that_sends') : '')" required>
                            <select class="form-select" id="destination" name="destination" required>
                                @foreach ($destinations as $destination)
                                    <option value="{{ $destination }}" data-k-currency="{{ $money[$destination]['currency'] ?? '' }}" @selected($arrivesIn === $destination)>{{ $nameOf($destination) }}{{ ($money[$destination]['currency'] ?? null) ? ' (' . $money[$destination]['currency'] . ')' : '' }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    </div>

                    <div class="k-tariff__parts">
                        @foreach ($parts as $part => $asked)
                            <fieldset>
                                <legend>{{ translate($part) }}</legend>
                                @foreach (array_intersect($asked, $figures) as $figure)
                                    <x-k.field :label="translate($figure)" :for="$figure" :required="!in_array($figure, $openEnded, true)">
                                        <span class="k-unit">
                                            <input class="form-control" type="text" inputmode="decimal" id="{{ $figure }}" name="{{ $figure }}"
                                                   value="{{ old($figure) }}"
                                                   placeholder="{{ $figure === 'free_over' ? translate('never_free') : (in_array($figure, $openEnded, true) ? translate('and_above') : '0') }}"
                                                   @required(!in_array($figure, $openEnded, true))>
                                            @unless ($isWeight($figure))<span class="k-unit__of" data-k-unit-of-route>{{ $money[$arrivesIn]['currency'] ?? '' }}</span>@endunless
                                        </span>
                                    </x-k.field>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                    <x-k.line :label="translate('this_rate_is_in_use')" for="is_active" kind="switch" :hint="translate('off_it_is_kept_here_and_no_basket_is_charged_by_it')">
                        <label class="switcher" for="is_active"><input class="switcher_input" type="checkbox" id="is_active" name="is_active" value="1" @checked(old('is_active'))><span class="switcher_control"></span></label>
                    </x-k.line>
                </x-k.part>
                <x-k.save :making="true">
                    <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
                </x-k.save>
            </form>
        </x-k.maker>

        <header class="k-ways__head">
            <div>
                <h2>{{ translate('the_rates_a_person_entered') }} <span class="k-tab__count k-num">{{ count($rates) }}</span></h2>
                <p>{{ translate('the_narrowest_band_that_fits_a_parcel_is_the_one_charged') }}</p>
            </div>
        </header>

        @if (count($rates) === 0)
            <x-k.empty scene="van" :title="translate('no_route_has_been_priced_yet')" :text="translate('a_route_with_no_rate_is_charged_the_shipping_method_s_own_cost')">
                <x-slot:action><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('price_a_route') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @else
            {{-- A route is a road between two flags; every parcel it carries lies on it by its weight, with what it pays. --}}
            <div class="k-tariff">
                @foreach (collect($rates)->groupBy(fn (object $rate): string => $rate->source . ' ' . $rate->destination) as $bands)
                    @php
                        $route = $bands->first();
                        $heaviest = max(1, (float) $bands->max(fn (object $band): float => (float) ($band->max_weight ?? $band->min_weight * 1.5 ?: 1)));
                    @endphp
                    <section class="k-pane k-tariff__route">
                        <header>
                            <x-k.flag :market="$route->source" :size="38" />
                            <i class="k-tariff__road" aria-hidden="true"></i>
                            <x-k.flag :market="$route->destination" :size="38" />
                            <h3>{{ strtr(translate('from_one_market_to_another'), [':from' => $nameOf($route->source), ':to' => $nameOf($route->destination)]) }}</h3>
                        </header>
                        <ul>
                            @foreach ($bands as $rate)
                                @php($until = (float) ($rate->max_weight ?? $heaviest))
                                <li @class(['k-tariff__band', 'is-off' => !$rate->is_active])>
                                    <div class="k-tariff__weight">
                                        <b>{{ $range((float) $rate->min_weight, $rate->max_weight === null ? null : (float) $rate->max_weight) }} <small>{{ translate('kg') }}</small></b>
                                        <i aria-hidden="true" style="--k-start: {{ round(min(1, $rate->min_weight / $heaviest), 3) }}; --k-share: {{ round(max(.04, ($until - $rate->min_weight) / $heaviest), 3) }}"></i>
                                    </div>
                                    <p class="k-tariff__worth"><span>{{ translate('order_value') }}</span>
                                        <b>{{ (float) $rate->min_order_value === 0.0 && $rate->max_order_value === null ? translate('any_value') : $range(amountWithoutCode(amount: $rate->min_order_value, currencyCode: $rate->currency), $rate->max_order_value === null ? null : amountWithoutCode(amount: $rate->max_order_value, currencyCode: $rate->currency)) }}</b></p>
                                    <p class="k-tariff__pays">
                                        <b class="k-out__sign">{{ amountWithCode(amount: $rate->base_cost, currencyCode: $rate->currency) }}</b>
                                        <span>{{ translate('per_kg_cost') }}: {{ amountWithoutCode(amount: $rate->per_kg_cost, currencyCode: $rate->currency) }}</span>
                                        <span>{{ $rate->free_over === null ? translate('never_free') : translate('free_over') . ': ' . amountWithoutCode(amount: $rate->free_over, currencyCode: $rate->currency) }}</span>
                                    </p>
                                    @if (($money[$rate->destination]['currency'] ?? $rate->currency) !== $rate->currency)
                                        <p class="k-tariff__idle">{{ strtr(translate('this_price_is_never_charged_the_market_sells_in_another_money'), [':market' => $nameOf($rate->destination), ':money' => $money[$rate->destination]['currency']]) }}</p>
                                    @endif
                                    <div class="k-tariff__do">
                                        <form action="{{ route('admin.shipping.route-rates.switch', $rate->id) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="is_active" value="{{ $rate->is_active ? 0 : 1 }}">
                                            <x-k.badge :tone="$rate->is_active ? 'success' : 'neutral'">{{ $rate->is_active ? translate('in_use') : translate('not_in_use') }}</x-k.badge>
                                            <x-k.button type="submit" size="sm">{{ $rate->is_active ? translate('stop_using_it') : translate('start_using_it') }}</x-k.button>
                                        </form>
                                        <form action="{{ route('admin.shipping.route-rates.destroy', $rate->id) }}" method="POST" data-k-asks="{{ translate('this_price_is_removed_and_an_order_on_this_road_no_longer_pays_it') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="k-round k-round--small" aria-label="{{ translate('remove') }}" data-k-tip="{{ translate('remove') }}"><x-k.icon name="trash" :size="16" /></button>
                                        </form>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif
    </div>
@endif
@endsection
