{{-- What the platform still owes a shop out of what it sold, and where the rest went. A wallet that adds several currencies says so once and is written without a sign.
     Expects `seller`, `walletMoney`, `title`. --}}
@php
    $wallet = $seller->wallet;
    $says = fn ($amount): string => $walletMoney->addsSeveralCurrencies()
        ? amountInFigures(amount: $walletMoney->figure(amount: $amount ?? 0), decimals: $walletMoney->decimals())
        : $walletMoney->written(amount: $amount ?? 0);
    $road = [
        'here' => max(0, (float) $wallet?->total_earning),
        'asked' => max(0, (float) $wallet?->pending_withdraw),
        'paid' => max(0, (float) $wallet?->withdrawn),
    ];
    $whole = array_sum($road);
    $shares = $whole > 0 ? array_map(fn (float $part): float => round($part / $whole * 100, 2), array_filter($road)) : [];
@endphp
<section class="k-owes" id="order_stats">
    <h2 class="k-title">{{ $title }}</h2>
    <p class="k-owes__lead">{{ translate('what_the_shop_may_ask_for_now') }}</p>
    <p class="k-owes__figure k-num">{{ $says($wallet?->total_earning) }}</p>
    @if ($walletMoney->addsSeveralCurrencies())<p class="k-owes__note"><x-k.icon name="info" :size="16" /> {{ translate('several_currencies_added_together') }}</p>@endif
    @if ($shares)
        <div class="k-owes__road" aria-hidden="true">@foreach ($shares as $name => $share)<i class="is-{{ $name }}" style="--k-share: {{ $share }}"></i>@endforeach</div>
    @endif
    <dl class="k-owes__rows">
        <div class="is-asked"><dt>{{ translate('pending_Withdraw') }}</dt> <dd class="k-num">{{ $says($wallet?->pending_withdraw) }}</dd></div>
        <div class="is-paid"><dt>{{ translate('already_Withdrawn') }}</dt> <dd class="k-num">{{ $says($wallet?->withdrawn) }}</dd></div>
        <div><dt>{{ translate('total_Commission_given') }}</dt> <dd class="k-num">{{ $says($wallet?->commission_given) }}</dd></div>
        <div><dt>{{ translate('total_tax_given') }}</dt> <dd class="k-num">{{ $says($wallet?->total_tax_collected) }}</dd></div>
        <div><dt>{{ translate('total_delivery_charge_earned') }}</dt> <dd class="k-num">{{ $says($wallet?->delivery_charge_earned) }}</dd></div>
        <div><dt>{{ translate('collected_cash') }}</dt> <dd class="k-num">{{ $says($wallet?->collected_cash) }}</dd></div>
    </dl>
</section>
