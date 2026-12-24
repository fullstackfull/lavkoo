{{-- Which tax is in the total of an order that crosses a border (h:189). Nothing on any other order: the controller hands null. --}}
@if (!empty($orderTax))
    <div class="alert alert-info d-flex align-items-start gap-2 mb-3" role="note" data-order-tax-notice>
        <i class="tio-info-outined mt-1" aria-hidden="true"></i>
        <div class="fs-13">@include('partials.order._tax-in-words', ['orderTax' => $orderTax])</div>
    </div>
@endif
