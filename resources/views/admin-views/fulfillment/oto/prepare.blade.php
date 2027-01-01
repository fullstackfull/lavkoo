@extends('layouts.admin.app')

@section('title', translate('oto_prepare_a_parcel') . ' #' . $order->id)

@section('content')
    @php
        $was = static fn (string $field, mixed $else = null): mixed => request()->input($field, old($field, $else));
        $money = static fn (float $amount, string $currency): string => amountWithCode($amount, $currency);
    @endphp
    <x-k.area name="supply" script />
    <div class="content container-fluid k-oto">
        <x-k.page-header :title="translate($replaces ? 'oto_prepare_a_replacement' : 'oto_prepare_a_parcel')" :subtitle="translate('order') . ' #' . $order->id" :back="route('admin.orders.details', ['id' => $order->id])" />
        @if ($said || $errors->any())
            <p class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span>@if ($said)<b>{{ $said }}</b>@endif @foreach ($errors->all() as $error)<b>{{ $error }}</b>@endforeach</span></p>
        @endif
        @if ($places->every(static fn (array $of): bool => $of['places']->isEmpty()))
            <x-k.empty scene="rings_link" :title="translate('oto_no_places_yet')" :text="translate('oto_no_places_used_help')"><x-slot:action><x-k.button variant="primary" :href="route('admin.fulfillment-providers.oto.show', [$places->keys()->first(), 'places'])">{{ translate('oto_tab_places') }}</x-k.button></x-slot:action></x-k.empty>
        @else
        <x-k.bench>
            <form method="POST" id="oto-parcel" action="{{ route('admin.fulfillment-providers.oto.parcels.preview', $order->id) }}" class="k-pane k-sheet">@csrf
                @if ($replaces)<input type="hidden" name="replaces" value="{{ $replaces }}">@endif
                <x-k.part :title="translate('oto_from_where')">
                    <x-k.line :label="translate('oto_send_from')" for="from" required><select class="form-control" id="from" name="from" required>
                        @foreach ($places as $accountId => $of)<optgroup label="{{ $of['account']->name }}, {{ translate($of['account']->environment->labelKey()) }}">@foreach ($of['places'] as $place)<option value="{{ $accountId }}:{{ $place->code }}" @selected($was('from') === $accountId . ':' . $place->code)>{{ $place->title }}</option>@endforeach</optgroup>@endforeach
                    </select></x-k.line>
                </x-k.part>
                <x-k.part :title="translate('oto_what_goes_in')" :lead="translate('oto_what_goes_in_help')">
                    @foreach ($lines as $line)
                        @continue(!$replaces && $line->left === 0)
                        <x-k.line :label="$line->title" :for="'unit-' . $line->id" :hint="$replaces ? null : translate('oto_left_to_send') . ': ' . $line->left"><input class="form-control" type="number" min="0" @unless ($replaces) max="{{ $line->left }}" @endunless id="unit-{{ $line->id }}" name="units[{{ $line->id }}]" value="{{ $was('units.' . $line->id, $replaces ? 0 : $line->left) }}"></x-k.line>
                    @endforeach
                    <x-k.line :label="translate('oto_weight_kg')" for="weight_kg" :hint="translate('oto_weight_kg_help')"><input class="form-control" type="number" step="0.001" min="0" id="weight_kg" name="weight_kg" value="{{ $was('weight_kg') }}"></x-k.line>
                    <x-k.line :label="translate('oto_size_cm')" :hint="translate('oto_size_cm_help')"><div class="k-oto__sizes">@foreach (['length_cm', 'width_cm', 'height_cm'] as $side)<input class="form-control" type="number" step="0.1" min="0" name="{{ $side }}" aria-label="{{ translate('oto_' . $side) }}" placeholder="{{ translate('oto_' . $side) }}" value="{{ $was($side) }}">@endforeach</div></x-k.line>
                    <x-k.line :label="translate('oto_boxes')" for="boxes"><input class="form-control" type="number" min="1" max="100" id="boxes" name="boxes" value="{{ $was('boxes', 1) }}"></x-k.line>
                </x-k.part>
                <x-k.part :title="translate('oto_to_where')" :lead="$address['city'] ?? null">
                    <x-k.line :label="translate('oto_city_at_oto')" for="place" :hint="translate('oto_city_at_oto_help')">
                        <input class="form-control" type="search" name="city_word" value="{{ $cityWord }}" aria-label="{{ translate('city') }}">
                        <select class="form-control" id="place" name="place"><option value="">{{ translate('oto_the_linked_city') }}</option>@foreach ($cities as $city)<option value="{{ $city->identity }}" @selected($was('place') === $city->identity)>{{ implode(', ', array_filter([$city->city_word, $city->state_word])) }}</option>@endforeach</select>
                    </x-k.line>
                </x-k.part>
                <x-k.part :title="translate('oto_only_to_another_country')" :lead="translate('oto_only_to_another_country_help')">
                    <x-k.line :label="translate('oto_customs_description')" for="customs_description"><input class="form-control" id="customs_description" name="customs_description" maxlength="191" value="{{ $was('customs_description') }}"></x-k.line>
                    <x-k.line :label="translate('oto_customs_value')" for="customs_value"><div class="k-oto__sizes"><input class="form-control" type="number" step="0.001" min="0" id="customs_value" name="customs_value" value="{{ $was('customs_value') }}"><input class="form-control" dir="ltr" name="customs_currency" maxlength="3" aria-label="{{ translate('currency') }}" placeholder="{{ translate('currency') }}" value="{{ $was('customs_currency') }}"></div></x-k.line>
                </x-k.part>
                <div class="k-save"><button class="k-btn k-btn--{{ $plan ? 'secondary' : 'primary' }}" type="submit"><x-k.icon name="search" :size="17" />{{ translate($plan ? 'oto_look_again' : 'oto_see_the_offers') }}</button></div>
            </form>

            <x-slot:side>
                @if ($plan)
                    <section class="k-dock__beside k-oto__asides">
                        <h2 class="k-title">{{ translate('oto_this_will_be_sent') }}</h2>
                        <x-k.facts lines :items="[
                            [translate('oto_send_from'), $plan['pickup']->title],
                            [translate('oto_city_at_oto'), $plan['destination']->cityWord],
                            [translate('oto_weight_kg'), $plan['weight']],
                            [translate('oto_units'), array_sum($plan['units'])],
                            [translate('items_total'), $money($plan['money']->itemsTotal, $plan['money']->currency)],
                            [translate('cash_to_collect'), $plan['money']->codAmount > 0 ? $money($plan['money']->codAmount, $plan['money']->currency) : translate('oto_no_cash')],
                            [translate('oto_price_is_kept_until'), dateForItsReaders($plan['valid_until'], 'h:i A')],
                        ]" />
                        @if ($plan['account']->bool('dry_run', true))<p role="note">{{ translate('oto_only_rehearses_note') }}</p>@endif
                        <h2 class="k-title">{{ translate('oto_offers') }}</h2>
                        @if ($plan['allowed'] === [])<p class="k-harbour__wrong" role="alert"><x-k.icon name="alert" :size="18" /><span>{{ translate('oto_no_allowed_carrier_for_this_parcel') }}</span></p>@endif
                        @php($wanted = $plan['customers']?->among($plan['allowed']))
                        @if ($plan['customers'])<p role="note">{{ translate('oto_the_customer_chose') }}: <bdi>{{ $plan['customers']->option_name }}</bdi>@if ($plan['customers']->slot_day), {{ dateForItsReaders($plan['customers']->slot_day, 'j M') }} <bdi dir="ltr">{{ $plan['customers']->slot_from }} - {{ $plan['customers']->slot_to }}</bdi>@endif. @unless ($wanted){{ translate('oto_what_the_customer_chose_is_not_offered_now') }}@endunless</p>@endif
                        @foreach ($plan['allowed'] as $offer)
                            <label class="k-choice"><input class="form-check-input" type="radio" form="oto-parcel" name="option_id" value="{{ $offer->optionId }}" @checked($wanted ? $wanted->optionId === $offer->optionId : $loop->first)><input type="hidden" form="oto-parcel" name="seen[{{ $offer->optionId }}]" value="{{ $offer->costs($plan['money']->codAmount) }}">
                                <span class="k-oto__offer"><b><bdi>{{ $offer->name }}</bdi></b> <b class="k-num" dir="ltr">{{ $money($offer->costs($plan['money']->codAmount), $offer->currency) }}</b>
                                <small>{{ implode(', ', array_filter([
                                    translate('oto_contract_' . $offer->contract),
                                    $offer->promisedOn ? translate('oto_promised') . ': ' . dateForItsReaders(\Illuminate\Support\Carbon::parse($offer->promisedOn), 'j M') : $offer->time,
                                    $offer->cutOff ? translate('oto_cut_off') . ': ' . $offer->cutOff : null,
                                ])) }}</small></span></label>
                        @endforeach
                        <p><small>{{ translate('oto_cost_is_the_shops') }}</small></p>
                        @if ($plan['allowed'] !== [])<button class="k-btn k-btn--primary" type="submit" form="oto-parcel" formaction="{{ route('admin.fulfillment-providers.oto.parcels.make', $order->id) }}"><x-k.icon name="check" :size="17" />{{ translate('oto_make_this_parcel') }}</button>@endif
                        @if ($plan['left_out'] !== [])
                            <details><summary>{{ translate('oto_left_out') }} <span class="k-num">{{ count($plan['left_out']) }}</span></summary><ul>@foreach ($plan['left_out'] as ['offer' => $offer, 'reason' => $reason])<li><bdi>{{ $offer->name }}</bdi>: {{ translate($reason) }}</li>@endforeach</ul></details>
                        @endif
                    </section>
                @else
                    <x-k.empty icon="truck" :title="translate('oto_offers_come_here')" :text="translate('oto_offers_come_here_help')" />
                @endif
            </x-slot:side>
        </x-k.bench>
        @endif
    </div>
@endsection
