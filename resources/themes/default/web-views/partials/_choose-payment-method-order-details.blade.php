{{-- What is still to pay on one of the customer's own orders. The ways to pay and the form of a transfer are the same files as for an order that was looked up (order/_bought). --}}
<div class="modal fade order-choose-payment-method-modal" id="choosePaymentMethodModal-{{ $order['id'] }}" tabindex="-1" aria-labelledby="choosePaymentMethodModalLabel-{{ $order['id'] }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <button class="lk-window__shut lk-rest__shut" type="button" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            <div class="modal-body lk-window__body cash-on-delivery-section">
                @include('web-views.order.partials._choose-payment-method-modal', [
                    'own' => true,
                    'isPhysicalProduct' => $order->details()->whereHas('product', fn ($query) => $query->where('product_type', 'physical'))->exists(),
                    'cashOnDeliveryStatus' => is_array($cashOnDeliveryStatus) ? $cashOnDeliveryStatus['status'] ?? 0 : $cashOnDeliveryStatus,
                    'digitalPayment' => getWebConfig(name: 'digital_payment')['status'] ?? 0,
                    'walletStatus' => getWebConfig(name: 'wallet_status'),
                ])
            </div>
            @if (isset($offlinePaymentMethods) && $offlinePaymentStatus['status'])
                <div class="modal-body lk-window__body offline-payment-section d-none">
                    <x-lk.button kind="text" icon="chevron-start" directional class="back-to-cod">{{ translate('Go_Back') }}</x-lk.button>
                    @include('web-views.order.partials._pay-the-rest-by-hand')
                </div>
            @endif
        </div>
    </div>
</div>
