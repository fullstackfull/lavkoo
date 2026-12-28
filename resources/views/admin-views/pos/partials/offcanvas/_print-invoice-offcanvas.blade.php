@php
    use App\Utils\OrderManager;

    session(['last_order' => false]);
    $changeDue = $order->payment_method === 'cash' ? OrderManager::getOrderTotalPriceSummary(order: $order)['changeAmount'] : 0;
@endphp
{{-- The sale is done: its receipt comes out of the slot, is printed, and the next customer is served. --}}
<div class="offcanvas offcanvas-end k-asks k-done" tabindex="-1" id="print-invoice" aria-labelledby="printInvoiceLabel">
    <div class="offcanvas-header">
        <h2 id="printInvoiceLabel">{{ translate('the_sale_is_done') }}</h2>
        <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
    </div>
    <div class="offcanvas-body">
        @if ($changeDue > 0)<p class="k-done__back"><span>{{ translate('give_the_customer_back') }}</span> <b class="k-num">{{ orderMoney(order: $order, amount: $changeDue) }}</b></p>@endif
        <div class="k-done__slot" aria-hidden="true"></div>
        <div class="k-done__paper" id="printableArea">
            @include('admin-views.pos.order.invoice')
        </div>
    </div>
    <div class="offcanvas-footer k-asks__foot">
        <button type="button" id="print_invoice" class="k-btn k-btn--primary action-print-pos-invoice" data-print="#printableArea"><x-k.icon name="print" :size="18" /> {{ translate('print_the_receipt') }}</button>
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="offcanvas">{{ translate('new_sale') }}</button>
    </div>
</div>
