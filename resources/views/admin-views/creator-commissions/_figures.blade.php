{{-- Expected, approved and paid, each apart and each currency for itself. Pass $sums (CommissionFigures::byCurrency()) and $isTrial. --}}
<div class="k-earned__currencies">
    @forelse ($sums as $currency => $sum)
        <dl class="k-earned">
            <div><dt>{{ translate('expected') }}</dt><dd class="k-num">{{ amountWithCode(amount: $sum['expected'], currencyCode: $currency) }}</dd></div>
            @unless ($isTrial)
                <div class="is-owed"><dt>{{ $sum['approved'] < 0 ? translate('taken_off_the_next_payment') : translate('approved_and_not_paid') }}</dt><dd class="k-num">{{ amountWithCode(amount: abs($sum['approved']), currencyCode: $currency) }}</dd></div>
                <div><dt>{{ translate('line_is_paid') }}</dt><dd class="k-num">{{ amountWithCode(amount: $sum['paid'], currencyCode: $currency) }}</dd></div>
            @endunless
        </dl>
    @empty
        <p class="k-earned__none">{{ translate('nothing_is_earned_yet') }}</p>
    @endforelse
</div>
