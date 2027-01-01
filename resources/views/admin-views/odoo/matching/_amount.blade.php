@if (($amount ?? null) === null)<span class="k-match-none">{{ translate('nothing_was_said') }}</span>@else<bdi class="k-num">{{ amountWithCode(amount: $amount, currencyCode: $currency) }}</bdi>@endif
