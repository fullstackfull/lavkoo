{{-- The wallets of all vendors as they stand today, whatever the period: what they may take out, what waits for the answer, and what they have. --}}
@php
    $inWords = app(\App\Services\Localization\AmountInWords::class);
    $ways = ['withdrawable_balance' => ['withdrawble_Balance', 1], 'pending_withdraw' => ['pending_Withdraws', 2], 'already_withdrawn' => ['already_Withdrawn', 4]];
    $inAll = array_sum(array_map(static fn (string $way): float => max(0.0, (float) ($payment_data[$way] ?? 0)), array_keys($ways)));
@endphp
<x-k.pane class="k-paid" :title="translate('vendor_Wallet_Status')">
    <div class="k-paid__all">
        <div><b dir="ltr">{{ $inWords->besideItsSign(figure: getFormatCurrency(amount: $walletMoney->figure(amount: $payment_data['wallet_amount'] ?? 0)), sign: $walletMoney->addsSeveralCurrencies() ? '' : $walletMoney->sign(), isSignFirst: true, gap: '') }}</b></div>
        <span>{{ $walletMoney->addsSeveralCurrencies() ? translate('several_currencies_added_together') : translate('wallet_Amount') }}</span>
    </div>
    <div class="k-ribbon" aria-hidden="true">
        @foreach ($ways as $way => [$words, $slice])
            @if ($inAll > 0 && ($payment_data[$way] ?? 0) > 0)
                <i @class(['k-ribbon__part', 'is-hatched' => $way === 'pending_withdraw']) data-k-slice="{{ $slice }}" style="--k-share: {{ round($payment_data[$way] / $inAll * 100, 2) }}" data-k-tip="{{ translate($words) }}" data-k-tip-note="{{ percentInFigures(figure: round($payment_data[$way] / $inAll * 100, 1)) }}"></i>
            @endif
        @endforeach
    </div>
    <ul class="k-paid__ways">
        @foreach ($ways as $way => [$words, $slice])
            <li data-k-slice="{{ $slice }}">
                <span>{{ translate($words) }}</span>
                <span class="k-paid__sums"><b>{{ $walletMoney->addsSeveralCurrencies() ? amountInFigures(amount: $walletMoney->figure(amount: $payment_data[$way] ?? 0), decimals: $walletMoney->decimals()) : $walletMoney->written(amount: $payment_data[$way] ?? 0) }}</b></span>
            </li>
        @endforeach
    </ul>
</x-k.pane>
