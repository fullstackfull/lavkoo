{{--
    The company that sold a till's order, on the receipt the till prints: the lines the order's own invoice prints (partials/invoice/_issuer),
    in the type of the receipt. Needs $issuerLines of OrderInvoiceIssuer, and is included only where an order records its company: every other
    receipt prints the address it always printed.
--}}
@use('App\Services\Storefront\OrderInvoiceIssuer')
@foreach($issuerLines as $issuerLine)
        <p class="fs-12 mb-0">
            @if($issuerLine['label'] !== null){{ OrderInvoiceIssuer::wordsOf($issuerLine['label']) }} : @endif{{ $issuerLine['value'] }}
        </p>
@endforeach
