@if ($orderTax->rates !== [])
    <strong>{{ $orderTax->ratesInWords() }}</strong>
@endif
<span>{{ $orderTax->standing() }}</span>
<span>{{ translate('sold_from') }}: {{ $orderTax->seller() }}.</span>
@if ($orderTax->notice())
    <span>{{ $orderTax->notice() }}</span>
@endif
