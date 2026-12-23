{{-- The tax the customer was shown before paying, as the order keeps it (h:189). No row on an order that keeps none. --}}
@php($orderTax = \App\Services\Shipping\OrderCustomsQuote::taxOf($order['id']))
@if ($orderTax !== null)
    <tr data-kept-tax>
        <td colspan="2" class="px-2 pt-1 pb-1 text-left text-start text-dark fs-12">@include('partials.order._tax-in-words', ['orderTax' => $orderTax])</td>
    </tr>
@endif
