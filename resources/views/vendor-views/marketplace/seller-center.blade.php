@extends('layouts.vendor.app')

@section('title', translate('seller_center'))

@php
    $v = $overview['verification'];
    $p = $overview['performance'];
    $f = $overview['finance'];
    $s = $overview['sla'];
    $pct = fn ($x) => number_format(((float) $x) * 100, 1) . '%';
    $tier = $p['tier'] ?? 'new';
    $isMissingPapers = $v['required_for_payout'] && !in_array($v['status'], ['verified', 'not_required']);
    $owes = collect($account)->contains(fn (array $held): bool => $held['withdrawable'] < 0);
    $lit = [
        'papers' => !$isMissingPapers && in_array($v['status'], ['verified', 'not_required', 'pending']),
        'doing' => !in_array($tier, ['watch', 'at_risk']),
        'money' => !$owes && !in_array($f['recent_payout_status'], ['rejected', 'failed']),
        'word' => $s['open_breach_count'] === null || $s['open_breach_count'] === 0,
    ];
    $asking = count(array_filter($lit, fn (bool $isLit): bool => !$isLit));
    $whereTheLastOneIs = match ($f['recent_payout_status']) {
        null => null,
        'requested' => translate('you_asked_for_this_payout'),
        'under_review' => translate('under_review'),
        'approved' => translate('approved'),
        'processing' => translate('is_being_sent'),
        'paid' => translate('sent_to_you'),
        default => translate($f['recent_payout_status']),
    };
@endphp

@section('content')
    <x-k.area name="shop-self" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_center')" :subtitle="translate('your_verification_performance_finances_and_service_standing_in_one_place')" />

        <section class="k-house k-night" aria-label="{{ translate('seller_center') }}">
            <p class="k-house__said">{{ $asking === 0 ? translate('all_four_windows_are_lit_nothing_is_asked_of_you') : translate('a_dark_window_waits_for_you') }}</p>
            <ul>
                <li class="{{ $lit['papers'] ? 'is-lit' : '' }}">
                    <a class="k-house__window" href="{{ route('vendor.business-settings.seller-verification.index') }}" tabindex="-1" aria-hidden="true"><x-k.scene name="card" :height="104" /></a>
                    <h2>{{ translate('account_verification') }}</h2>
                    <p class="k-house__state">{{ translate($v['status']) }}</p>
                    <div>
                        @if ($isMissingPapers)<p>{{ translate('verification_is_required_before_you_can_withdraw') }}</p>@endif
                    </div>
                    <a class="k-house__go" href="{{ route('vendor.business-settings.seller-verification.index') }}">{{ translate('to_your_papers') }}</a>
                </li>
                <li class="{{ $lit['doing'] ? 'is-lit' : '' }}">
                    <a class="k-house__window" href="{{ route('vendor.business-settings.seller-scorecard.index') }}" tabindex="-1" aria-hidden="true"><x-k.scene name="lipstick_chart" :height="104" /></a>
                    <h2>{{ translate('performance') }}</h2>
                    <p class="k-house__state">{{ translate($tier) }}</p>
                    <dl>
                        <div><dt>{{ translate('orders') }}</dt><dd class="k-num">{{ number_format($p['orders_total'] ?? 0) }}</dd></div>
                        <div><dt>{{ translate('delivered') }}</dt><dd class="k-num">{{ $pct($p['fulfillment_rate'] ?? 0) }}</dd></div>
                    </dl>
                    <a class="k-house__go" href="{{ route('vendor.business-settings.seller-scorecard.index') }}">{{ translate('to_the_dials') }}</a>
                </li>
                <li class="{{ $lit['money'] ? 'is-lit' : '' }}">
                    <a class="k-house__window" href="{{ route('vendor.business-settings.payouts.index') }}" tabindex="-1" aria-hidden="true"><x-k.scene name="receipt" :height="104" /></a>
                    <h2>{{ translate('finance') }}</h2>
                    @foreach ($account as $code => $held)
                        <p class="k-house__state"><span class="k-num">{{ accountMoney((string) $code, abs($held['withdrawable'])) }}</span> <small>{{ $held['withdrawable'] < 0 ? translate('comes_off_your_next_earnings') : translate('withdrawable') }}</small></p>
                    @endforeach
                    @if (!$account)<p class="k-house__state">{{ translate('no_earnings_yet') }}</p>@endif
                    <dl>
                        @foreach ($account as $code => $held)
                            <div><dt>{{ translate('pending') }}</dt><dd class="k-num">{{ accountMoney((string) $code, $held['pending']) }}</dd></div>
                        @endforeach
                        @if ($whereTheLastOneIs)<div><dt>{{ translate('last_payout') }}</dt><dd>{{ $whereTheLastOneIs }}</dd></div>@endif
                    </dl>
                    <a class="k-house__go" href="{{ route('vendor.business-settings.payouts.index') }}">{{ translate('payouts') }}</a>
                </li>
                <li class="{{ $lit['word'] ? 'is-lit' : '' }}">
                    <a class="k-house__window" href="{{ route('vendor.business-settings.seller-scorecard.index') }}" tabindex="-1" aria-hidden="true"><x-k.scene name="hourglass" :height="104" /></a>
                    <h2>{{ translate('service_standing') }}</h2>
                    <p class="k-house__state">
                        @if ($s['open_breach_count'] === null) {{ translate('measured_for_the_whole_shop_only') }}
                        @elseif ($s['open_breach_count'] > 0) {{ translate('open_breaches') }}: <span class="k-num">{{ $s['open_breach_count'] }}</span>
                        @else {{ translate('within_policy') }}
                        @endif
                    </p>
                    <div>
                        @foreach ($s['open_breaches'] as $b)<p>{{ translate($b->metric) }}</p>@endforeach
                    </div>
                    <a class="k-house__go" href="{{ route('vendor.business-settings.seller-scorecard.index') }}">{{ translate('see_what_is_measured') }}</a>
                </li>
            </ul>
        </section>
    </div>
@endsection
