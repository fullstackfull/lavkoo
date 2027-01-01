{{-- What a customer would see, beside what the shop knows of it. No provider is asked and nothing is paid. --}}
@extends('layouts.admin.app')

@section('title', translate('preview_of_paying'))

@php
    use App\Enums\Payments\PaymentChannel;
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Payments\Panel\PaymentPanelPermissionService;

    $seesAccounts = PaymentPanelPermissionService::seesAccounts();
    $offers = $preview->decision->offers;
    $known = static fn (?string $amount, ?string $currency): string => $amount === null ? translate('not_known') : amountWithCode(amount: $amount, currencyCode: $currency);
    $customerReads = static function (string $gateway) use ($content, $market): string {
        $field = isReadFromTheRight() ? 'name_ar' : 'name_en';

        return $content->offerOf(gateway: $gateway, market: $market->key)[$field] ?? $content->offerOf(gateway: $gateway)[$field] ?? NameOfAGateway::shown(key: $gateway);
    };
@endphp

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('preview_of_paying')" :subtitle="translate('no_provider_is_asked_and_nothing_is_paid')" />
        @include('admin-views.payments.gateways._head', ['current' => 'preview'])

        <form action="{{ route('admin.payments.gateways.preview') }}" method="get" class="k-pay-ask k-pay-ask--preview">
            @if ($isOneMarket)
                <input type="hidden" name="market" value="{{ $market->key }}">
            @else
                <x-k.field :label="translate('market')" for="preview-market"><select class="form-select" id="preview-market" name="market">@foreach ($markets as $one)<option value="{{ $one->key }}" @selected($one->key === $market->key)>{{ $one->name }}</option>@endforeach</select></x-k.field>
            @endif
            @if (count($companies) > 1)
                <x-k.field :label="translate('company_that_sells')" for="preview-company"><select class="form-select" id="preview-company" name="company"><option value="">{{ translate('the_one_of_the_market') }}</option>@foreach ($companies as $id => $company)<option value="{{ $id }}" @selected(request('company') == $id)>{{ $company }}</option>@endforeach</select></x-k.field>
            @endif
            <x-k.field :label="translate('currency')" for="preview-currency"><select class="form-select" id="preview-currency" name="currency"><option value="">{{ translate('the_one_of_the_market') }}</option>@foreach ($currencies as $currency)<option @selected(request('currency') === $currency)>{{ $currency }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('amount')" for="preview-amount"><input class="form-control k-num" id="preview-amount" name="amount" inputmode="decimal" dir="ltr" value="{{ $context->amount }}" placeholder="{{ number_format(100, $market->places, '.', '') }}"></x-k.field>
            <x-k.field :label="translate('channel')" for="preview-channel"><select class="form-select" id="preview-channel" name="channel">@foreach (PaymentChannel::cases() as $channel)<option value="{{ $channel->value }}" @selected($channel === $context->channel)>{{ \App\Services\Payments\Panel\WordsOfPaying::channel($channel->value) }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('address_of_delivery')" for="preview-to"><select class="form-select" id="preview-to" name="deliver_to"><option value="">{{ translate('in_the_same_market') }}</option>@foreach (\App\Enums\GlobalConstant::COUNTRIES as $country)<option value="{{ $country['code'] }}" @selected($context->deliverTo === $country['code'])>{{ $country['name'] }}</option>@endforeach</select></x-k.field>
            @if ($draft->isBegun)
                <x-k.field :label="translate('by_which_settings')" for="preview-of"><select class="form-select" id="preview-of" name="of"><option value="draft">{{ translate('your_draft') }}</option><option value="in_force" @selected(!$isOfTheDraft)>{{ translate('what_is_in_force') }}</option></select></x-k.field>
            @endif
            <x-k.button type="submit" variant="primary" icon="eye">{{ translate('show') }}</x-k.button>
        </form>

        @include('admin-views.payments.gateways._waits-to-be-moved')
        <div class="k-pay-preview">
            <section class="k-counter" aria-label="{{ translate('what_the_customer_sees') }}">
                <header><x-k.flag :market="$market->key" :size="26" /><span>{{ $market->name }}</span>@if ($context->amount !== null)<b>{{ amountWithCode(amount: $context->amount, currencyCode: $context->currency) }}</b>@endif</header>
                <h2>{{ translate('how_would_you_like_to_pay') }}</h2>
                @forelse ($offers as $offer)
                    @php($description = $overview->describe(key: $offer->gateway))
                    <div @class(['k-counter__way', 'is-chosen' => $offer->isDefault])>
                        <i aria-hidden="true"></i>
                        <span><b>{{ $customerReads($offer->gateway) }}</b><small>{{ sideBySide(array_map(static fn ($method): string => \App\Services\Payments\Panel\WordsOfPaying::way($method->value), $offer->methods)) }}</small></span>
                        @if ($description) @include('admin-views.payments.gateways._logo', ['gateway' => $description, 'name' => $offer->gateway]) @endif
                    </div>
                @empty
                    <p class="k-counter__none">{{ translate('no_gateway_is_offered_here_cash_transfer_and_wallet_follow_their_own_settings') }}</p>
                @endforelse
            </section>

            <div class="k-pay-preview__behind">
                <section class="k-pane k-pay-pad">
                    <h2 class="k-title">{{ translate('what_happens_behind_it') }}</h2>
                    @foreach ($offers as $offer)
                        @php($cost = $preview->costs[$offer->gateway])
                        <article class="k-behind">
                            <h3><b class="k-num">{{ $loop->iteration }}</b><bdi>{{ NameOfAGateway::shown(key: $offer->gateway) }}</bdi></h3>
                            <x-k.facts :items="[
                                [translate('merchant_account'), $seesAccounts ? ($offer->accountId === null ? (in_array($overview->describe(key: $offer->gateway)?->standing->value, ['manual', 'internal'], true) ? translate('no_account') : translate('its_old_settings')) : ($accounts[$offer->accountId]->label ?? translate('of_another_market'))) : null],
                                [translate('settles_in'), $offer->settlementCurrency ?? translate('not_known')],
                                [translate('fee_estimated'), $known($cost['fee'], $cost['currency'])],
                                [translate('net_estimated'), $known($cost['net'], $cost['currency'])],
                                [translate('why_this_account'), \App\Services\Payments\Panel\WordsOfPaying::because($offer->because)],
                            ]" />
                        </article>
                    @endforeach
                    @if ($context->amount === null)<p class="k-pay-quiet">{{ translate('write_an_amount_to_see_limits_and_fees') }}</p>@endif
                </section>
                <section class="k-pane k-pay-pad">
                    <h2 class="k-title">{{ translate('left_out_and_why') }}</h2>
                    <ul class="k-left-out">
                        @forelse ($preview->decision->excluded as $left)
                            <li><b><bdi>{{ NameOfAGateway::shown(key: $left->gateway) }}</bdi></b>@if ($seesAccounts && isset($accounts[$left->accountId]))<small><bdi>{{ $accounts[$left->accountId]->label }}</bdi></small>@endif<span>{{ \App\Services\Payments\Panel\WordsOfPaying::reason($left->reason->value) }}@if ($left->detail) <bdi>{{ $left->detail }}</bdi>@endif</span></li>
                        @empty
                            <li>{{ translate('nothing_is_left_out') }}</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    </div>
@endsection
