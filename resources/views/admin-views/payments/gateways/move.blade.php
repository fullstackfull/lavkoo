@extends('layouts.admin.app')

@php($name = \App\Services\Payments\NameOfAGateway::shown(key: $gateway->key))
@php($says = \App\Services\Payments\Panel\WordsOfPaying::class)
@section('title', translate('move_to_the_new_settings'))

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate($plan->isMoved ? 'it_runs_on_the_new_settings' : 'move_to_the_new_settings')" :subtitle="sideBySide([$name, $chosen->name])"
                         :back="route('admin.payments.gateways.show', ['gateway' => $gateway->key])" :back-label="$name" />
        @include('admin-views.payments.gateways._head')
        @unless ($isOneMarket)
            <nav class="k-pay-markets" aria-label="{{ translate('market') }}">
                @foreach ($markets as $key => $market)<a href="{{ route('admin.payments.gateways.move', ['gateway' => $gateway->key, 'market' => $key]) }}" @if ($key === $chosen->key) aria-current="page" @endif><x-k.flag :market="$key" :size="24" /><span>{{ $market->name }}</span></a>@endforeach
            </nav>
        @endunless
        <section class="k-pane k-publish">
            @if ($plan->isMoved)
                <h2>{{ translate('its_accounts_and_its_order_are_chosen_in_these_pages') }}</h2>
                <p class="k-pay-quiet">{{ translate('taken_back_it_runs_as_it_did_before_and_every_payment_it_took_keeps_its_account') }}</p>
            @else
                <h2>{{ translate('it_runs_on_its_old_settings_in_this_market') }}</h2>
                <p class="k-pay-quiet">{{ translate('what_you_write_here_counts_for_it_only_after_it_is_moved') }}</p>
                @if ($plan->from === \App\Services\Payments\Engine\Move\MovePlan::FROM_NOTHING)
                    @if ($plan->problems === [])<p class="k-pay-note"><x-k.icon name="alert" :size="17" /><span>{{ translate('no_customer_is_offered_it_there_today_so_there_is_no_account_to_take_along') }}</span></p>@endif
                @else
                    <x-k.facts :items="[
                        [translate('merchant_account'), $account?->label ?? translate($plan->accountId === null ? 'one_is_made_of_the_keys_it_uses_now' : 'of_another_market')],
                        [translate('keys_it_takes_along'), $plan->namesOfTheKeys() === [] ? translate('those_the_account_holds') : sideBySide(array_map($says::named(...), $plan->namesOfTheKeys()))],
                        [translate('mode'), translate($plan->environment === 'live' ? 'live' : 'test')],
                        [translate('currency'), $plan->currency],
                    ]" />
                @endif
                @if ($plan->problems !== [])
                    <div class="k-pay-warn" role="alert"><x-k.icon name="alert" :size="20" /><div>@foreach ($plan->problems as $problem)<p>{{ $says::named($problem) }}</p>@endforeach</div></div>
                @elseif ($differences === [])
                    <p class="k-pay-note"><x-k.icon name="check" :size="17" /><span>{{ translate('a_customer_is_offered_the_same_as_today') }}</span></p>
                @else
                    <div class="k-pay-warn"><x-k.icon name="alert" :size="20" /><div><p>{{ translate('for_a_customer_this_changes') }}: {{ sideBySide(array_map($says::moved(...), $differences)) }}</p></div></div>
                @endif
                @if (array_intersect($plan->problems, ['say_whose_merchant_account_this_is', 'say_the_region_of_this_account']) !== [])
                    <form method="get" class="k-pay-fields">
                        <input type="hidden" name="market" value="{{ $chosen->key }}">
                        @if ($companies !== [])<x-k.field :label="translate('company_it_belongs_to')" for="move-owner"><select class="form-select" id="move-owner" name="owner"><option value="">{{ translate('choose') }}</option>@foreach ($companies as $id => $company)<option value="{{ $id }}" @selected(($asked['owner'] ?? null) == $id)>{{ $company }}</option>@endforeach</select></x-k.field>@endif
                        @if ($gateway->regions !== [])<x-k.field :label="translate('region_at_the_provider')" for="move-region"><select class="form-select" id="move-region" name="region"><option value="">{{ translate('choose') }}</option>@foreach (array_keys($gateway->regions) as $region)<option value="{{ $region }}" @selected(($asked['region'] ?? null) === $region)>{{ \App\Services\Payments\Panel\WordsOfPaying::region($region) }}</option>@endforeach</select></x-k.field>@endif
                        <x-k.button type="submit">{{ translate('look_again') }}</x-k.button>
                    </form>
                @endif
            @endif
            @if ($mayMove && ($plan->isMoved || $plan->problems === []))
                <form action="{{ $plan->isMoved ? route('admin.payments.gateways.move.back', ['gateway' => $gateway->key]) : route('admin.payments.gateways.move.do', ['gateway' => $gateway->key]) }}" method="post" autocomplete="off">
                    @csrf
                    <input type="hidden" name="market" value="{{ $chosen->key }}">
                    @foreach (array_filter($asked) as $field => $value)@if ($field !== 'market')<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endif @endforeach
                    <x-k.step-up id="move" action="integration_switch" class="k-pay-sure" />
                    <div class="k-pay-keep">
                        <p>{{ sideBySide([$name, $chosen->name]) }}</p>
                        <x-k.button type="submit" :variant="$plan->isMoved ? 'danger' : 'primary'">{{ translate($plan->isMoved ? 'take_it_back_to_its_old_settings' : 'move_it_in_this_market') }}</x-k.button>
                    </div>
                </form>
            @endif
        </section>
    </div>
@endsection
