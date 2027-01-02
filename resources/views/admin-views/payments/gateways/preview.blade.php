{{-- What a customer would see, beside what the shop knows of it. No provider is asked and nothing is paid. --}}
@extends('layouts.admin.app')

@section('title', translate('preview_of_paying'))

@php
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Payments\Panel\PaymentPanelPermissionService;
    use App\Services\Payments\Panel\WordsOfPaying;

    $seesAccounts = PaymentPanelPermissionService::seesAccounts();
    $offers = $preview->decision->offers;
    $known = static fn (?string $amount, ?string $currency): string => $amount === null ? translate('not_known') : amountWithCode(amount: $amount, currencyCode: $currency);
    $customerReads = static function (string $gateway) use ($content, $market): string {
        $field = isReadFromTheRight() ? 'name_ar' : 'name_en';

        return $content->offerOf(gateway: $gateway, market: $market->key)[$field] ?? $content->offerOf(gateway: $gateway)[$field] ?? NameOfAGateway::shown(key: $gateway);
    };
    $standsForAWay = static fn ($offer): bool => $offer->name() !== $offer->gateway;
    $wayOf = static fn ($offer): string => $offer->way->programme === null ? WordsOfPaying::way($offer->way->kind->value) : WordsOfPaying::programme($offer->way->programme);
@endphp

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('preview_of_paying')" :subtitle="translate('no_provider_is_asked_and_nothing_is_paid')" />
        @include('admin-views.payments.gateways._head', ['current' => 'preview'])

        <form action="{{ route('admin.payments.gateways.preview') }}" method="get" class="k-pay-ask k-pay-ask--preview">
            @include('admin-views.payments.gateways._ask')
            @if ($draft->isBegun)
                <x-k.field :label="translate('by_which_settings')" for="preview-of"><select class="form-select" id="preview-of" name="of"><option value="draft">{{ translate('your_draft') }}</option><option value="in_force" @selected(!$isOfTheDraft)>{{ translate('what_is_in_force') }}</option></select></x-k.field>
            @endif
            <x-k.button type="submit" variant="primary" icon="eye">{{ translate('show') }}</x-k.button>
        </form>

        @include('admin-views.payments.gateways._basket')
        @include('admin-views.payments.gateways._waits-to-be-moved')
        <div class="k-pay-preview">
            <section class="k-counter" aria-label="{{ translate('what_the_customer_sees') }}">
                <header><x-k.flag :market="$market->key" :size="26" /><span>{{ $market->name }}</span>@if ($context->amount !== null)<b>{{ amountWithCode(amount: $context->amount, currencyCode: $context->currency) }}</b>@endif</header>
                <h2>{{ translate('how_would_you_like_to_pay') }}</h2>
                @forelse ($offers as $offer)
                    @php($description = $overview->describe(key: $offer->gateway))
                    <div @class(['k-counter__way', 'is-chosen' => $offer->isDefault])>
                        <i aria-hidden="true"></i>
                        <span><b>{{ $standsForAWay($offer) ? $wayOf($offer) : $customerReads($offer->gateway) }}</b><small>{{ match (true) { !$standsForAWay($offer) => sideBySide(array_map(static fn ($method): string => WordsOfPaying::way($method->value), $offer->methods)), $offer->way->programme !== null => WordsOfPaying::way($offer->way->kind->value), default => '' } }}</small>@unless ($offer->isShown)<small>{{ translate('not_shown_on_the_product_and_in_the_basket') }}</small>@endunless</span>
                        @if ($description) @include('admin-views.payments.gateways._logo', ['gateway' => $description, 'name' => $offer->gateway]) @endif
                    </div>
                @empty
                    <p class="k-counter__none">{{ translate('no_gateway_is_offered_here_cash_transfer_and_wallet_follow_their_own_settings') }}</p>
                @endforelse
                {{-- The sentence under the price of a product belongs to the plans; their part says here whether it would be shown, and why not. --}}
                @includeIf('admin-views.payments.gateways.plans._in-the-preview', ['market' => $market, 'context' => $context, 'basket' => $basket, 'offers' => $offers])
            </section>

            <div class="k-pay-preview__behind">
                <section class="k-pane k-pay-pad">
                    <h2 class="k-title">{{ translate('what_happens_behind_it') }}</h2>
                    @foreach ($offers as $offer)
                        @php($cost = $preview->costs[$offer->name()])
                        @php($card = $seesAccounts ? $accounts[$offer->accountId] ?? null : null)
                        @php($server = $overview->describe(key: $offer->gateway)?->regions[$card?->region] ?? null)
                        <article class="k-behind">
                            <h3><b class="k-num">{{ $loop->iteration }}</b><bdi>{{ $standsForAWay($offer) ? sideBySide([$wayOf($offer), NameOfAGateway::shown(key: $offer->gateway)]) : NameOfAGateway::shown(key: $offer->gateway) }}</bdi></h3>
                            <x-k.facts :items="[
                                [translate('merchant_account'), $seesAccounts ? ($offer->accountId === null ? (in_array($overview->describe(key: $offer->gateway)?->standing->value, ['manual', 'internal'], true) ? translate('no_account') : translate('its_old_settings')) : ($accounts[$offer->accountId]->label ?? translate('of_another_market'))) : null],
                                [translate('who_collects'), $card?->companyName],
                                [translate('mode'), $card === null ? null : translate($card->isTest() ? 'test' : 'live')],
                                [translate('server_of_the_region'), $server === null ? null : (parse_url($server, PHP_URL_HOST) ?: $server)],
                                [translate('recorded_in_the_books_of'), $card === null ? null : ($companies[$context->company] ?? $market->companyName)],
                                [translate('settles_in'), $offer->settlementCurrency ?? translate('not_known')],
                                [translate('fee_estimated'), $known($cost['fee'], $cost['currency'])],
                                [translate('net_estimated'), $known($cost['net'], $cost['currency'])],
                                [translate('if_the_customer_wants_another_way'), $offer->staysOpen ? translate('they_wait_until_this_number_ends_because_nobody_can_cancel_it') : null],
                                [translate('why_this_account'), \App\Services\Payments\Panel\WordsOfPaying::because($offer->because)],
                            ]" />
                        </article>
                    @endforeach
                    <p class="k-pay-quiet">{{ translate($offers === [] || !$context->isEnoughToStart() ? 'a_payment_could_not_be_started_like_this' : 'a_payment_could_be_started_like_this') }}</p>
                    @if ($context->amount === null)<p class="k-pay-quiet">{{ translate('write_an_amount_to_see_limits_and_fees') }}</p>@endif
                </section>
                <section class="k-pane k-pay-pad">
                    <h2 class="k-title">{{ translate('left_out_and_why') }}</h2>
                    <ul class="k-left-out">
                        @forelse ($preview->decision->excluded as $left)
                            <li><b><bdi>{{ $left->way === null ? NameOfAGateway::shown(key: $left->gateway) : sideBySide([WordsOfPaying::wayByName($left->way), NameOfAGateway::shown(key: $left->gateway)]) }}</bdi></b>@if ($seesAccounts && isset($accounts[$left->accountId]))<small><bdi>{{ $accounts[$left->accountId]->label }}</bdi></small>@endif<span>{{ \App\Services\Payments\Panel\WordsOfPaying::reason($left->reason->value) }}@if ($left->detail) <bdi>{{ $left->detail }}</bdi>@endif</span></li>
                        @empty
                            <li>{{ translate('nothing_is_left_out') }}</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    </div>
@endsection
