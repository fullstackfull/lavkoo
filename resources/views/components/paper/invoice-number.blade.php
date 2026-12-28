{{-- The number under the name of a paper. An invoice gives its $order and is told its number, the one every copy of it carries; an order without one stands under its own. --}}
@use('App\Services\Storefront\InvoiceNumberAllocator')
@props(['number' => null, 'order' => null])
<span class="deed-number" dir="ltr">{{ $number ?? app(InvoiceNumberAllocator::class)->allocate($order) ?? $order['id'] }}</span>
