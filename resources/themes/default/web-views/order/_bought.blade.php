{{-- What was bought and what it came to, for whoever looked the order up; what is still owed is paid in the same window, which payment.js leads from part to part. --}}
<div class="modal fade order-choose-payment-method-modal" id="order-details" tabindex="-1" aria-labelledby="order_details_title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" id="order-view-details-modal">
            <div class="lk-window__head">
                <h2 class="lk-window__title modal-header-section" id="order_details_title">{{ translate('order') }} <bdi>#{{ $orderDetails['id'] }}</bdi></h2>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            </div>

            <div class="modal-body lk-window__body lk-bought" id="order-details-section">
                @if(($orderDetails['payment_method'] == 'cash_on_delivery' || $orderDetails?->latestEditHistory?->order_due_payment_method == 'cash_on_delivery') && $orderDetails['bring_change_amount'] > 0)
                    <x-lk.notice class="lk-open"><p>{{ translate('the_courier_brings_change_for') }} <strong><bdi>{{ amountWithCode(amount: $orderDetails['bring_change_amount'], currencyCode: $orderDetails['bring_change_amount_currency']) }}</bdi></strong></p></x-lk.notice>
                @endif
                @if($orderDetails->edited_status == 1 && ($orderDetails?->latestEditHistory?->order_due_payment_method == "offline_payment" || $orderDetails?->latestEditHistory?->order_due_payment_method == "cash_on_delivery" || $orderDetails?->latestEditHistory?->order_due_payment_status == "paid"))
                    {{-- Settled, or on its way to be: it stands with the payment on the receipt. --}}
                @elseif($orderDetails->edited_status == 1 && $orderDetails?->latestEditHistory?->order_due_payment_status == 'unpaid' && $orderDetails?->latestEditHistory?->order_due_payment_method != "offline_payment" && $orderDetails?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" && $orderDetails?->latestEditHistory?->order_due_amount > 0)
                    <x-lk.notice kind="warning" class="lk-open" :title="translate('Pay_Due_Bill')">
                        <p>{{ translate('the_shop_changed_your_order_and_this_is_still_to_pay_before_it_goes_on') }}</p>
                        <div class="lk-open__do">
                            <x-lk.price :now="webCurrencyConverter(amount: $orderDetails['edit_due_amount'])" />
                            <x-lk.button kind="main" small class="pay-now-btn">{{ translate('Pay_Now') }}</x-lk.button>
                        </div>
                    </x-lk.notice>
                @elseif($orderDetails->edited_status == 1 && $orderDetails?->latestEditHistory?->order_return_payment_status === 'pending')
                    <x-lk.notice kind="good" class="lk-open" :title="translate('Amount_to_Be_Returned')">
                        <p>{{ translate('the_shop_changed_your_order_and_gives_you_this_back') }}</p>
                        <div class="lk-open__do"><x-lk.price :now="webCurrencyConverter($orderDetails['edit_return_amount'])" /></div>
                    </x-lk.notice>
                @endif

                <div class="lk-bought__both">
                    <ul class="lk-pieces">
                        @foreach($orderDetails->details as $order_details)
                            @php($productDetails = $order_details?->product ?? json_decode($order_details->product_details))
                            @php($digitalProductType = $order_details?->product?->digital_product_type ?? ($productDetails->digital_product_type ?? null))
                            <li>
                                <x-lk.arch :src="getStorageImages(path: $order_details?->product?->thumbnail_full_url, type: 'product')" :width="128" :height="160" />
                                <div>
                                    <b dir="auto">{{ Str::limit($productDetails->name, 50) }}</b>
                                    @if($order_details->variant)<p><bdi>{{ $order_details['variant'] }}</bdi></p>@endif
                                    <p><bdi>{{ $order_details->qty }} × {{ webCurrencyConverter($order_details['price']) }}</bdi></p>
                                    @if ($orderDetails['payment_status'] == 'paid' && ($digitalProductType === 'ready_product' || ($digitalProductType === 'ready_after_sell' && $order_details->digital_file_after_sell)))
                                        <x-lk.button small icon="download" class="action-digital-product-download-track-order" data-link="{{ route('digital-product-download', $order_details->id) }}">{{ translate('download') }}</x-lk.button>
                                    @endif
                                </div>
                                <x-lk.price :now="webCurrencyConverter(($order_details['price'] * $order_details['qty']) - $order_details['discount'])" />
                            </li>
                        @endforeach
                    </ul>
                    @include('web-views.users-profile.orders._receipt', ['order' => $orderDetails, 'isLookedUp' => true])
                </div>
            </div>

            <div class="modal-body lk-window__body d-none" id="payment-method-section">
                @include('web-views.order.partials._choose-payment-method-modal', ['order' => $orderDetails])
            </div>

            @if (isset($offlinePaymentMethods) && $offlinePaymentStatus['status'])
                <div class="modal-body lk-window__body d-none" id="offline-payment-section">
                    <x-lk.button kind="text" icon="chevron-start" directional class="back-to-payment-method">{{ translate('Go_Back') }}</x-lk.button>
                    <form action="{{ route('customer.customer-order-edit-pay-amount') }}" method="post" class="needs-validation form-loading-button-form lk-transfer">
                        @csrf
                        <input type="hidden" name="payment_method" value="offline">
                        <input type="hidden" name="order_id" value="{{ $orderDetails['id'] }}">
                        <input type="hidden" name="payment_platform" value="web">
                        <p>{{ translate('pay_your_bill_using_any_of_the_payment_method_below_and_input_the_required_information_in_the_form') }}</p>
                        <x-lk.field :label="translate('payment_Method')" for="pay_offline_method_{{ $orderDetails['id'] }}">
                            <x-lk.select>
                                <select class="pay_offline_method" id="pay_offline_method_{{ $orderDetails['id'] }}" data-edit-due="{{ $orderDetails['edit_due_amount'] }}" data-order-id="{{ $orderDetails['id'] }}" name="payment_by" required>
                                    <option value="" disabled selected>{{ translate('select_Payment_Method') }}</option>
                                    @foreach ($offlinePaymentMethods as $method)
                                        <option value="{{ $method->id }}">{{ $method->method_name }}</option>
                                    @endforeach
                                </select>
                            </x-lk.select>
                        </x-lk.field>
                        <div id="payment_method_field_{{$orderDetails['id']}}"></div>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
