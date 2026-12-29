{{-- Which tax is in the total of an order that crosses a border (h:189). Nothing on any other order: the controller hands null. --}}
@if (!empty($orderTax))
    <x-lk.notice role="note" data-order-tax-notice>@include('partials.order._tax-in-words', ['orderTax' => $orderTax])</x-lk.notice>
@endif
