@extends('layouts.admin.app')

@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
@php
    // A shop of one country sends through its own mail and message settings, so what is left to read here is what never arrived.
    $isAboutMarkets = $accountsPerMarketAreOn || StorefrontResolver::fromConfig()->isEnabled();
    $itsName = $isAboutMarkets ? translate('notification_accounts_per_market') : translate('messages_that_were_never_delivered');
    $result = session('mail_account_test_result');
    $names = [
        'host' => translate('host'), 'port' => translate('port'), 'encryption' => translate('encryption'), 'from_address' => translate('from_address'),
        'username' => translate('username'), 'password' => translate('password'),
    ];
    $marks = ['mail' => ['icon' => 'mail', 'name' => translate('email')], 'sms' => ['icon' => 'message', 'name' => translate('sms')], 'whatsapp' => ['icon' => 'send', 'name' => translate('WhatsApp')], 'push' => ['icon' => 'bell', 'name' => translate('push_notification')]];
    $shared = collect($rows)->firstWhere('is_shared', true);
    $sharedCarries = $shared && $shared['channels'][$mailChannel]['configured'] && $shared['channels'][$mailChannel]['active'];
    // The market somebody has just tried stays open; else the first one is.
    $opened = old('country', is_array($result) ? $result['market'] : ($rows[0]['country'] ?? null));
@endphp

@section('title', $itsName)

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$itsName" />

        @if ($isAboutMarkets && !$accountsPerMarketAreOn)
            <div class="k-refused is-told" role="note"><x-k.icon name="info" :size="20" /><p>{{ translate('accounts_per_market_are_switched_off_so_nothing_reads_these_accounts_yet') }}</p></div>
        @endif

        @if ($errors->any())
            <div class="k-refused" role="alert"><x-k.icon name="alert" :size="20" /><div>@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div></div>
        @endif

        @if (is_array($result))
            <div @class(['k-refused', 'is-good' => $result['sent']]) role="alert" id="mail-account-test-result">
                <x-k.icon :name="$result['sent'] ? 'check' : 'alert'" :size="20" />
                <div>
                    <b>{{ $result['sent'] ? translate('the_test_email_was_accepted_by_the_mail_server') : translate('the_test_email_was_not_sent') }}</b>
                    <p>{{ translate('market') }}: <x-k.flag :market="$result['market']" :size="16" /> {{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $result['market']) }}</p>
                    <p>{{ $result['own_account'] ? translate('it_left_through_this_markets_own_account') : translate('it_left_through_the_shared_account_because_this_market_has_none_of_its_own') }}</p>
                    @if ($result['host'])<p>{{ translate('host') }}: <bdi dir="ltr">{{ $result['host'] }}</bdi></p>@endif
                    @if ($result['from'])<p>{{ translate('from_address') }}: <bdi dir="ltr">{{ $result['from'] }}</bdi></p>@endif
                    @if ($result['error'])<p>{{ translate('the_mail_server_answered') }}: <bdi dir="auto">{{ $result['error'] }}</bdi></p>@endif
                </div>
            </div>
        @endif

        @if (!$isAboutMarkets)
            @if (empty($undelivered))
                <x-k.empty scene="rings_link" :title="($rows[0]['recording_attempts'] ?? false) ? translate('no_undelivered_messages') : translate('it_is_not_recorded_whether_messages_arrive')" />
            @endif
        @elseif (count($rows) === 0)
            <x-k.empty scene="lock" :title="translate('no_market_is_yours_to_configure')" />
        @else
            <section class="k-pane k-night k-stage k-mobile" aria-labelledby="k-mobile-name">
                <h2 id="k-mobile-name">{{ translate('who_sends_in_each_market') }}</h2>
                <p>{{ translate('each_market_can_send_through_its_own_account_and_a_market_without_one_sends_through_the_shared_account') }}</p>
                <div class="k-mobile__shared"><x-k.scene name="megaphone" :height="96" /><span>{{ translate('the_shared_account') }}<small @class(['is-good' => $sharedCarries])>@if ($sharedCarries){{ translate('in_use') }}@else<a href="{{ route('admin.third-party.mail.index') }}">{{ translate('leaves_through_the_mail_settings_of_the_shop') }}</a>@endif</small></span></div>
                <ul class="k-mobile__markets">
                    @foreach ($rows as $row)
                        @php($own = ! $row['is_shared'] && $row['channels'][$mailChannel]['configured'] && $row['channels'][$mailChannel]['active'])
                        <li @class(['is-own' => $own, 'is-carried' => ! $own])>
                            <a href="#market-{{ $row['country'] }}" data-k-opens="market-{{ $row['country'] }}"><x-k.flag :market="$row['country']" :size="40" /><b>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $row['country']) }}</b><small>{{ $own ? translate('an_account_of_its_own') : translate('the_shared_account') }}</small></a>
                        </li>
                    @endforeach
                </ul>
            </section>

            <div class="k-marketrows">
                @foreach ($rows as $row)
                    @include('admin-views.notification-accounts._market', ['open' => $opened === $row['country']])
                @endforeach
            </div>
        @endif

        {{-- The messages that used up the whole attempt budget and still did not go, narrowed to this employee's own markets. It
             names a template key and the provider's own words, and never an address: the log stores a digest of the recipient. --}}
        @if (!empty($undelivered))
            <section class="k-part" aria-labelledby="k-undelivered-name">
                <header class="k-part__head"><h2 @class(['k-part__title', 'visually-hidden' => !$isAboutMarkets]) id="k-undelivered-name">{{ translate('messages_that_were_never_delivered') }}</h2></header>
                <ol class="k-leaflets">
                    @foreach ($undelivered as $attempt)
                        <li class="k-leaflet is-returned">
                            <span class="k-leaflet__mark"><x-k.icon :name="$marks[$attempt['channel']]['icon'] ?? 'mail'" :size="20" /></span>
                            <div class="k-leaflet__said">
                                <b>{{ $marks[$attempt['channel']]['name'] ?? $attempt['channel'] }}@if ($attempt['recipient_type'] ?? null) {{ translate('to') }} {{ ['customer' => translate('customer'), 'vendor' => translate('vendor'), 'seller' => translate('vendor'), 'admin' => translate('admin'), 'delivery_man' => translate('delivery_man')][$attempt['recipient_type']] ?? $attempt['recipient_type'] }}@endif</b>
                                <p dir="auto">{{ translate('provider_answer') }}: {{ $attempt['provider_error'] ?? '-' }}</p>
                                <small>{{ translate('template') }}: <bdi dir="ltr">{{ $attempt['template_key'] }}</bdi></small>
                            </div>
                            <div class="k-leaflet__side">
                                @if (StorefrontChoice::isTold(country: $attempt['storefront_country'] ?? null))<span><x-k.flag :market="$attempt['storefront_country']" :size="18" /> {{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $attempt['storefront_country']) }}</span>@elseif ($isAboutMarkets && empty($attempt['storefront_country']))<span>{{ translate('every_storefront') }}</span>@endif
                                <span>{{ translate('attempts') }}: <span class="k-num">{{ $attempt['attempt'] }}</span></span>
                                <time>{{ ($attempt['created_at'] ?? null) ? dateForItsReaders($attempt['created_at'], 'j M Y, H:i') : '-' }}</time>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>
@endsection
