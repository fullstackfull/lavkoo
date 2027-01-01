@php
    $inMoney = static fn (string $amount): string => amountWithCode(amount: $amount, currencyCode: $price->currency);
    $kilograms = $price->chargedGrams === null ? null : rtrim(rtrim(amountInFigures(amount: $price->chargedGrams / 1000, decimals: 3), '0'), '.') . ' ' . translate('kilogram_short');
@endphp
<dl class="k-made-of">
    @foreach ($price->parts as $part => $amount)<div><dt>{{ translate($part) }}</dt><dd class="k-num">{{ $inMoney($amount) }}</dd></div>@endforeach
    <div><dt>{{ translate('tax_beside_the_price') }}</dt><dd class="k-num">{{ $price->tax === null ? translate('not_written_down') : $inMoney($price->tax) }}</dd></div>
    @if ($price->preparing)<div><dt>{{ translate('preparing_the_goods') }}</dt><dd class="k-num">{{ amountWithCode(amount: $price->preparing->amount, currencyCode: $price->preparing->currency) }}</dd></div>@endif
    @if ($kilograms)<div><dt>{{ translate('the_weight_it_is_charged_by') }}</dt><dd class="k-num">{{ $kilograms }}</dd></div>@endif
    @if ($price->days !== null)<div><dt>{{ translate('days_the_company_promises') }}</dt><dd class="k-num">{{ $price->days }}</dd></div>@endif
    @if ($price->until)<div><dt>{{ translate('the_price_holds_until') }}</dt><dd>{{ dateForItsReaders(date: $price->until, format: 'j F Y') }}</dd></div>@endif
</dl>
@if ($price->contractId)<a class="k-made-of__whence" href="{{ route('admin.operational-costs.contracts.show', $price->contractId) }}">{{ strtr(translate('the_contract_in_its_version'), [':number' => $price->contractVersion]) }}</a>@endif
