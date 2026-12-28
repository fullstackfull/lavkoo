{{-- The number the company that sold gave this sale, as a line of the till's receipt: the one every copy of its invoice carries. Printing the receipt gives it, $isOnlyRead only shows the one there is. --}}
@use('App\Services\Storefront\InvoiceNumberAllocator')
@php($seriesNumber = ($isOnlyRead ?? false) ? app(InvoiceNumberAllocator::class)->of($order) : app(InvoiceNumberAllocator::class)->allocate($order))
@if ($seriesNumber !== null)
    <div><dt>{{ translate('invoice_number') }}</dt><dd><bdi>{{ $seriesNumber }}</bdi></dd></div>
@endif
