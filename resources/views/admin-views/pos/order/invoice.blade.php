<link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/pos-invoice.css') }}">
<?php
$orderTotalPriceSummary = \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order);
$issuerLines = \App\Services\Storefront\OrderInvoiceIssuer::lines($order);
?>
<div class="width-363px border px-3 py-2">
    <div class="text-center pt-3 overflow-wrap-anywhere">
        <div class="mb-10px">
            <img class="pos-logo" src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo') ?? getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}" alt="company logo">
            <h2 class="font-size-16px line-height-1 text-body px-1 mb-0">{{ getWebConfig(name: 'company_name') }}</h2>
        </div>
@if($issuerLines === null)
        <p class="fs-12 mb-0">
            {{getWebConfig('shop_address')}}
        </p>
@endif
@includeWhen($issuerLines !== null, 'partials.invoice._receipt-issuer')
    </div>
    <span class="dashed-hr"></span>

    <table class="w-100 text-body fs-12 overflow-wrap-anywhere">
        <tbody>
            <tr>
                <td class="text-center text-dark">{{ translate('order_ID') }} : {{ $order['id'] }}</td>
            </tr>
@include('partials.invoice._receipt-series-number')
            <tr>
                <td class="text-center text-dark"><span dir="ltr">{{ date('d/M/Y h:i a', strtotime($order['created_at'])) }}</span></td>
            </tr>
        </tbody>
    </table>
    <span class="dashed-hr"></span>

    @if($order->customer)
        <table class="w-100 text-body fs-12 overflow-wrap-anywhere">
            <tbody>
                <tr>
                    <td>{{ translate('customer_name') }}</td>
                    <td colspan="2"></td>
                    <td class="text-end text-dark">{{$order->customer['f_name'].' '.$order->customer['l_name']}}</td>
                </tr>
                @if ($order->customer->id !=0)
                <tr>
                    <td>{{ translate('phone') }}</td>
                    <td colspan="2"></td>
                    <td class="text-end text-dark"><span dir="ltr">{{$order->customer['phone']}}</span></td>
                </tr>
                @endif
            </tbody>
        </table>
        <span class="dashed-hr"></span>
    @endif

    <table class="w-100 text-body fs-12 overflow-wrap-anywhere text-nowrap td-p-1">

        <tbody>
        @php($sub_total=0)
        @php($total_dis_on_pro=0)
        @php($product_price=0)
        @php($total_product_price=0)
        @php($ext_discount=0)
        @php($coupon_discount=0)
        @foreach($order->details as $detail)
            @if($detail->product)
                <tr>
                    <td>{{ $loop->iteration }}.</td>
                    <td colspan="2"></td>
                    <td class="text-wrap">
                        <span> {{ Str::limit($detail->product['name'], 200) }}</span><br>
                        @php($detailVariationArray=json_decode($detail['variation'], true))
                        @php($detailVariationCount=0)
                        @foreach($detailVariationArray as $key1 => $variation)
                            @if(!empty($key1) && !empty($variation))
                                @php($detailVariationCount++)
                            @endif
                        @endforeach
                        @if($detail->product->product_type == 'physical' && $detailVariationCount > 0)
                            <strong><u>{{ translate('variation') }} : </u></strong>
                            @foreach($detailVariationArray as $key1 => $variation)
                                @if(!empty($key1) && !empty($variation))
                                    <div class="font-size-sm text-body text-dark">
                                        <span>{{ translate($key1) }}:</span>
                                        <span class="font-weight-bold">{{ $variation }}</span>
                                    </div>
                                @endif
                            @endforeach
                        @endif

                        @if(isset($detail['discount']) && $detail['discount'] > 0)
                            {{ translate('discount') }} :
                            {{ orderMoney(order: $order, amount: $detail['discount']) }}
                        @endif
                    </td>
                    <td colspan="2"></td>
                    <td class="text-dark">
                        x{{$detail['qty']}}
                    </td>
                    <td colspan="2"></td>
                    <td class="text-end text-dark">
                        @php($amount=($detail['price']*$detail['qty'])-$detail['discount'])
                        @php($product_price = $detail['price']*$detail['qty'])
                        {{ orderMoney(order: $order, amount: $amount) }}
                    </td>
                </tr>
                @php($sub_total+=$amount)
                @php($total_product_price+=$product_price)
            @endif
        @endforeach
        </tbody>
    </table>
    <span class="dashed-hr"></span>

    <table class="w-100 text-body fs-12 overflow-wrap-anywhere">
        <tr>
            <td>{{ translate('items_Price') }}:</td>
            <td colspan="2"></td>
            <td class="text-end text-dark">{{orderMoney(order: $order, amount: $orderTotalPriceSummary['itemPrice']) }}</td>
        </tr>
        <tr>
            <td>{{ translate('item_discount') }}:</td>
            <td colspan="2"></td>
            <td class="text-end text-dark">{{orderMoney(order: $order, amount: $orderTotalPriceSummary['itemDiscount']) }}</td>
        </tr>
        <tr>
            <td>{{ translate('extra_discount') }}:</td>
            <td colspan="2"></td>
            <td class="text-end text-dark">{{orderMoney(order: $order, amount: $orderTotalPriceSummary['extraDiscount']) }}</td>
        </tr>
        <tr>
            <td>{{ translate('subtotal') }}:</td>
            <td colspan="2"></td>
            <td class="text-end text-dark">{{orderMoney(order: $order, amount: $orderTotalPriceSummary['subTotal']) }}</td>
        </tr>

        @php($systemTaxConfig = getTaxModuleSystemTypesConfig())
        @if(($systemTaxConfig['SystemTaxVat']['is_active'] ?? false) && !$systemTaxConfig['is_included'])
            <tr>
                <td>{{ translate('tax') }} / {{ translate('VAT') }}:</td>
                <td colspan="2"></td>
                <td class="text-end text-dark">{{orderMoney(order: $order, amount: $orderTotalPriceSummary['taxTotal']) }}</td>
            </tr>
        @endif

        <tr>
            <td>{{ translate('coupon_discount') }}:</td>
            <td colspan="2"></td>
            <td class="text-end text-dark"><span dir="ltr">-{{ orderMoney(order: $order, amount: $orderTotalPriceSummary['couponDiscount']) }}</span></td>
        </tr>
        @if($orderTotalPriceSummary['referAndEarnDiscount'] > 0)
            <tr>
                <td>{{ translate('referral_discount') }}:</td>
                <td colspan="2"></td>
                <td class="text-end text-dark">{{ orderMoney(order: $order, amount: $orderTotalPriceSummary['referAndEarnDiscount']) }}</td>
            </tr>
        @endif
        <tr>
            <td class="text-dark">
                {{ translate('total') }}
                <span class="fs-10 fw-medium">{{ $orderTotalPriceSummary['tax_model'] == 'include' ? '('.translate('Tax_:_Inc.').')' : '' }}</span>
                :
            </td>
            <td colspan="2"></td>
            <td class="text-end text-dark">
                {{ orderMoney(order: $order, amount: $orderTotalPriceSummary['totalAmount']) }}
            </td>
        </tr>
        @if ($order->order_type == 'pos' || $order->order_type == 'POS')
            <tr>
                <td colspan="4">
                    <span class="dashed-hr"></span>
                </td>
            </tr>
            <tr>
                <td>
                    {{ translate('paid_by') }}:
                </td>
                <td colspan="2"></td>
                <td class="text-end">
                    {{ translate($order->payment_method) }}
                </td>
            </tr>

            <tr>
                <td>
                    {{ translate('Paid_Amount') }}:
                </td>
                <td colspan="2"></td>
                <td class="text-end">
                    {{ orderMoney(order: $order, amount: $orderTotalPriceSummary['paidAmount']) }}
                </td>
            </tr>

            <tr>
                <td>
                    {{ translate('Change_Amount') }}:
                </td>
                <td colspan="2"></td>
                <td class="text-end">
                    {{ orderMoney(order: $order, amount: $orderTotalPriceSummary['changeAmount']) }}
                </td>
            </tr>
        @endif
    </table>
    <span class="dashed-hr"></span>

    <p class="text-center mb-0 text-dark fs-12 overflow-wrap-anywhere">
        {{ translate('thank_you_for_buying._please_visit') }} {{ getWebConfig(name: 'company_name') }} <span class="text-lowercase">{{ translate('again') }}</span>.
    </p>
    <span class="dashed-hr"></span>

    <p class="text-center mb-0 text-dark fs-12 overflow-wrap-anywhere">
        {{ translate('Powered_by') }} {{ getWebConfig(name: 'company_name') }}, {{ translate('phone') }} : <span dir="ltr">{{ getWebConfig('company_phone') }}</span>
    </p>
</div>
