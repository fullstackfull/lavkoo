{{-- The number the invoice of this sale has in the series of the company that sold it, the same one every other copy of the invoice prints; nothing when the company numbers none.
    Printing the receipt gives the number out, reading the sale later ($isOnlyRead) only says it. --}}
@php
    use App\Services\Storefront\InvoiceNumberAllocator;

    $numbers = app(InvoiceNumberAllocator::class);
    $seriesNumber = ($isOnlyRead ?? false) ? $numbers->of($order) : $numbers->allocate($order);
@endphp
@if ($seriesNumber !== null)
    <div><dt>{{ translate('invoice_number') }}</dt><dd><bdi>{{ $seriesNumber }}</bdi></dd></div>
@endif
