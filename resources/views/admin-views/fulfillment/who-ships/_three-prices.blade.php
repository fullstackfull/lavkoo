@php $over = $money->billedOverTheContract(); @endphp
<dl class="k-three-prices">
    <div><dt>{{ translate('the_customer_pays_for_delivery') }}</dt><dd class="k-num">{{ $money->customerPays === null ? translate('not_known') : amountWithCode(amount: $money->customerPays, currencyCode: $money->currency) }}</dd></div>
    <div><dt>{{ translate('what_the_contract_says_it_costs') }}</dt><dd class="k-num">{{ $money->tariff === null ? translate('not_known') : amountWithCode(amount: $money->tariff->amount, currencyCode: $money->tariff->currency) }}</dd>
        @if ($money->whyNoTariff)<dd>{{ $money->whyNoTariff->text() }} {{ $money->whyNoTariff->repair() }}</dd>@endif</div>
    <div><dt>{{ translate('what_the_company_billed') }}</dt>
        @forelse ($money->real as $currency => $amount)<dd class="k-num">{{ amountWithCode(amount: $amount, currencyCode: $currency) }}</dd>@empty<dd class="k-num">{{ translate('nothing_was_billed_yet') }}</dd>@endforelse
        @if ($money->real !== [] && !$money->isRealWhole)<dd>{{ translate('a_part_of_it_was_not_billed_yet') }}</dd>@endif
        @if ($over !== null && (float) $over !== 0.0)<dd @class(['is-open' => (float) $over > 0])>{{ translate((float) $over > 0 ? 'more_than_the_contract_by' : 'less_than_the_contract_by') }} <bdi dir="ltr">{{ amountWithCode(amount: ltrim($over, '-'), currencyCode: $money->tariff->currency) }}</bdi></dd>@endif</div>
</dl>
@if ($money->tariff)<details><summary>{{ translate('how_the_price_of_the_contract_is_made') }}</summary>@include('admin-views.fulfillment.who-ships._contract-price', ['price' => $money->tariff])</details>@endif
