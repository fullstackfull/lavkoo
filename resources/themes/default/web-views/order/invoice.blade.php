@use('App\Services\Documents\PaperLogo')
@php
    use App\Services\Address\AddressSnapshot;
    use App\Services\Address\AddressSnapshotLines;
    use Illuminate\Support\Facades\Session;
    $currencyCode = getCurrencyCode(type: 'web');
    $lang = getDefaultLanguage();
    $direction = Session::get('direction') ?? 'ltr';
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{$direction}}"
      style="text-align: {{$direction === "rtl" ? 'right' : 'left'}};"
      xmlns="http://www.w3.org/1999/html">
<head>
    <meta charset="UTF-8">
    <title>{{ translate('invoice')}}</title>
    <meta http-equiv="Content-Type" content="text/html;"/>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.invoice._style')
</head>
<body>

<?php
$orderTotalPriceSummary = \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order);
?>
<div class="main-content">
    <table class="table invoice-head">
        <tbody>
        <tr>
            <td class="text-left p-2">
                <h1 class="fs-20 mb-2">{{ translate('Invoice') }}</h1>
            </td>
            <td class="text-right p-2">
                @if($logo = PaperLogo::path())
                    <img height="42" src="{{ $logo }}" alt="" class="logo">
                @endif
            </td>
        </tr>
        <tr>
            <td class="text-left px-2">
                <table>
                    <tbody>
                    <tr>
                        <td>
                            <p>{{ translate('Invoice_Date') }} : <span
                                    class="text-dark fw-semibold"> {{date('M d ,Y',strtotime($order['created_at']))}}</span>
                            </p>
                        </td>
                        @if($order['seller_is']!='admin' && isset($order['seller']) && $order['seller']->gst != null)
                            <td>
                                <p>{{ translate('GST') }} : <span
                                        class="text-dark fw-semibold">{{ $order['seller']->gst }}</span></p>
                            </td>
                        @endif
                    </tr>
                    </tbody>
                </table>
            </td>
            <td class="text-right px-2">
                @include('partials.invoice._issuer')
            </td>
        </tr>
        </tbody>
    </table>
    <table class="table mb-3">
        <tbody>
        <tr>
            <td colspan="3" class="p-2"></td>
        </tr>
        <tr>
            <td colspan="3" class="border-dashed-top px-2"></td>
        </tr>
        <tr>
            <td colspan="3" class="p-1"></td>
        </tr>
        <tr>
            <td class="text-left" colspan="2" width="62%">
                <table>
                    <tbody>
                    <tr>
                        <td class="px-2 pt-1 pb-1">{{ translate('Order_ID') }}</td>
                        <td class="px-2 pt-1 pb-1">: <span class="text-dark">#{{ $order->id }}</span></td>
                    </tr>
@include('partials.invoice._series-number')
                    <tr>
                        <td class="px-2 pt-1 pb-1">{{ translate('Status') }}</td>
                        <td class="px-2 pt-1 pb-1">:
                            <span class="text-dark">
                            {{ ucfirst(translateIfKnown(str_replace('_', ' ', $order->order_status))) }}
                        </span>
                        </td>
                    </tr>
                    <tr>
                        <td class="px-2 pt-1 pb-1">{{ translate('Date') }}</td>
                        <td class="px-2 pt-1 pb-1">: <span
                                class="text-dark">{{date('M d, Y',strtotime($order['created_at']))}}</span></td>
                    </tr>
                    </tbody>
                </table>
            </td>
            <td class="text-right">
                <table class="table text-right">
                    <tbody>
                    <tr>
                        <td class="px-2 pt-1 pb-1 text-right">
                            <p>{{ translate('Invoice_of') }} {{' ( '.$currencyCode.' )'}}</p>
                        </td>
                    </tr>
                    <tr>
                        <td class="px-2 pt-1 pb-1 text-right">
                            <h5 class="invoice-amount">
                                {{ webCurrencyConverter(amount: $orderTotalPriceSummary['totalAmount']) }}
                            </h5>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </td>
        </tr>
        <tr>
            <td colspan="3" class="p-1"></td>
        </tr>
        <tr>
            <td colspan="3" class="border-dashed-top p-2"></td>
        </tr>

        <tr>
            <td colspan="3">
                <table class="table">
                    <tbody>
                    <tr>
                        <td class="vertical-align-top">
                            <table>
                                <tbody>
                                <tr>
                                    <td class="px-2" colspan="3">
                                        <h5>{{ translate('Payment_Info') }}</h5>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="px-2 pt-1 pb-1">{{ translate('Method') }}</td>
                                    <td class="pt-1 pb-1">:</td>
                                    <td class="px-2 pt-1 pb-1"><span
                                            class="text-dark">{{ translateIfKnown(str_replace('_', ' ', $order->payment_method)) }}</span>
                                    </td>
                                </tr>
                                @if(!empty($order->transaction_ref))
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('reference_ID') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-dark">{{ $order->transaction_ref }}</span>
                                        </td>
                                    </tr>
                                @endif
                                @if($order->offlinePayments)
                                    @foreach ($order->offlinePayments?->payment_info as $key=>$item)
                                        @if (isset($item) && $key != 'method_id')
                                            <tr>
                                                <td class="px-2 pt-1 pb-1">{{ str_replace('_',' ',$key) }}</td>
                                                <td class="pt-1 pb-1">:</td>
                                                <td class="px-2 pt-1 pb-1"><span
                                                        class="text-dark">{{ $item }}</span>
                                                </td>
                                            </tr>
                                        @endif
                                    @endforeach
                                @endif

                                @if($order['edited_status'] == 1 && ($order?->latestEditHistory?->order_due_payment_status == "paid" || $order?->latestEditHistory?->order_due_payment_status == "cash_on_delivery"))
                                    <tr>
                                        <td colspan="3" class="px-2 pt-1 pb-1">
                                            <strong> {{ translate('Another_Payment_Info') }} </strong>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Status') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-success">{{ translate($order?->latestEditHistory?->order_due_payment_status) }}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Method') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-dark">{{translateIfKnown(str_replace('_',' ',$order?->latestEditHistory?->order_due_payment_method))}}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Due_Amount') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-dark">{{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_due_amount) }}</span>
                                        </td>
                                    </tr>
                                @elseif($order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == "returned")
                                    <tr>
                                        <td colspan="3" class="px-2 pt-1 pb-1">
                                            <strong>{{ translate('Amount_to_be_returned') }} </strong>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('After_editing_your_product_list_you_will_return_') }} {{ webCurrencyConverter(amount: $order?->latestEditHistory?->order_return_amount)  }}</td>
                                    </tr>
                                @endif
                                </tbody>
                            </table>
                        </td>
                        <td class="vertical-align-top border-{{$direction === "rtl" ? 'right' : 'left'}}">
                            <table>
                                <tbody>
                                @php($billingAddress = $order->billingAddressSnapshot())
                                @if($billingAddress)
                                    <tr>
                                        <td class="px-2" colspan="3">
                                            <h5>{{ translate('Billing_address') }} <span class="fw-normal">({{ addressTypeName(type: $billingAddress['address_type'] ?? '') }})</span>
                                            </h5>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Name') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1">
                                            {{ $billingAddress['contact_person_name'] ?? '' }}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Phone') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-dark" dir="ltr">{{ $billingAddress['phone'] ?? '' }}</span></td>
                                    </tr>
                                    @if(AddressSnapshot::isUnified($billingAddress))
                                        @foreach(AddressSnapshotLines::location($billingAddress) as $line)
                                            <tr>
                                                <td class="px-2 pt-1 pb-1 text-nowrap">{{ translate($line['label']) }}</td>
                                                <td class="pt-1 pb-1">:</td>
                                                <td class="px-2 pt-1 pb-1"><span
                                                        class="text-dark">{{ $line['value'] }}</span></td>
                                            </tr>
                                        @endforeach
                                    @else
                                        <tr>
                                            <td class="px-2 pt-1 pb-1 text-nowrap">{{ translate('City_/_Zip') }}</td>
                                            <td class="pt-1 pb-1">:</td>
                                            <td class="px-2 pt-1 pb-1"><span
                                                    class="text-dark">{{ $billingAddress['city'] ?? '' }} {{ $billingAddress['zip'] ?? '' }}</span></td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Address') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-dark">{{ $billingAddress['address'] ?? '' }}</span>
                                        </td>
                                    </tr>
                                @endif
                                </tbody>
                            </table>
                        </td>
                        <td class="vertical-align-top border-{{$direction === "rtl" ? 'right' : 'left'}}">
                            <table>
                                <tbody>
                                @php($shipping = $order->shippingAddressSnapshot())
                                @if($shipping)
                                    <tr>
                                        <td class="px-2" colspan="3">
                                            <h5>{{ translate('shipping_Address') }} <span class="fw-normal">({{ addressTypeName(type: $shipping['address_type'] ?? '') }})</span>
                                            </h5>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Name') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1">
                                            {{ $shipping['contact_person_name'] ?? '' }}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Phone') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-dark" dir="ltr">{{ $shipping['phone'] ?? '' }}</span></td>
                                    </tr>
                                    @if(AddressSnapshot::isUnified($shipping))
                                        @foreach(AddressSnapshotLines::location($shipping) as $line)
                                            <tr>
                                                <td class="px-2 pt-1 pb-1 text-nowrap">{{ translate($line['label']) }}</td>
                                                <td class="pt-1 pb-1">:</td>
                                                <td class="px-2 pt-1 pb-1"><span
                                                        class="text-dark">{{ $line['value'] }}</span></td>
                                            </tr>
                                        @endforeach
                                    @else
                                        <tr>
                                            <td class="px-2 pt-1 pb-1 text-nowrap">{{ translate('City_/_Zip') }}</td>
                                            <td class="pt-1 pb-1">:</td>
                                            <td class="px-2 pt-1 pb-1"><span
                                                    class="text-dark">{{ $shipping['city'] ?? '' }} {{ $shipping['zip'] ?? '' }}</span></td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">{{ translate('Address') }}</td>
                                        <td class="pt-1 pb-1">:</td>
                                        <td class="px-2 pt-1 pb-1"><span
                                                class="text-dark">{{ $shipping['address'] ?? '' }}</span>
                                        </td>
                                    </tr>
                                @else
                                    <tr>
                                        <td class="px-2" colspan="3">
                                            <h5>{{ translate('Customer_Info') }}
                                            </h5>
                                        </td>
                                    </tr>
                                    @if($order->is_guest)
                                        <tr>
                                            <td class="px-2 pt-1 pb-1">{{ translate('Name') }}</td>
                                            <td class="pt-1 pb-1">:</td>
                                            <td class="px-2 pt-1 pb-1"><span
                                                    class="text-danger">{{translate('guest_User')}}</span></td>
                                        </tr>
                                    @else
                                        <tr>
                                            <td class="px-2 pt-1 pb-1">{{ translate('Name') }}</td>
                                            <td class="pt-1 pb-1">:</td>
                                            <td class="px-2 pt-1 pb-1"><span
                                                    class="text-danger">{{ $order->customer !=null? $order->customer['f_name'].' '.$order->customer['l_name']:translate('name_not_found') }}</span>
                                            </td>
                                        </tr>
                                    @endif
                                    @if (isset($order->customer) && $order->customer['id']!=0)
                                        <tr>
                                            <td class="px-2 pt-1 pb-1">{{ translate('Email') }}</td>
                                            <td class="pt-1 pb-1">:</td>
                                            <td class="px-2 pt-1 pb-1"><span
                                                    class="text-dark">{{$order->customer !=null? $order->customer['email']: translate('email_not_found')}}</span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="px-2 pt-1 pb-1">{{ translate('Phone') }}</td>
                                            <td class="pt-1 pb-1">:</td>
                                            <td class="px-2 pt-1 pb-1"><span
                                                    class="text-dark" dir="ltr">{{$order->customer !=null? $order->customer['phone']: translate('phone_not_found')}}</span>
                                            </td>
                                        </tr>
                                    @endif
                                @endif
                                </tbody>
                            </table>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </td>
        </tr>
        </tbody>
    </table>
    <div class="border rounded">
        <table class="table invoice-items">
            <thead>
            <tr>
                <th class="p-2 text-left">{{ translate('Item_Description') }}</th>
                <th class="p-2 text-center">{{ translate('Qty') }}</th>
                <th class="p-2 text-right">{{ translate('Unit_Price') }}</th>
                <th class="p-2 text-right">{{ translate('Total') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($order->details as $key=>$details)
                @php($productDetails = $details?->product ?? json_decode($details->product_details))
                <tr>
                    <td class="px-2 pt-1 pb-1">
                        <h6 class="m-0">{{$productDetails->name}}</h6>
                        @if($details['variant'])
                            <p class="m-0">{{ translate('variation')}} : {{$details['variant']}}</p>
                        @endif
                    </td>
                    <td class="px-2 pt-1 pb-1 text-center">{{$details->qty}}</td>
                    <td class="px-2 pt-1 pb-1 text-right">{{ webCurrencyConverter(amount: $details['price']) }}</td>
                    <td class="px-2 pt-1 pb-1 text-right">{{ webCurrencyConverter(amount: $details['price'] * $details['qty']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <table class="table">
            <tbody>
            <tr>
                <td colspan="4">
                    <table class="table">
                        <tbody>
                        <tr>
                            <td class="text-right">
                                <table class="ml-auto">
                                    <tbody>
                                    @if($order['edited_status'] == 1)
                                        <tr>
                                            <td colspan="2" class="note text-left mb-3">#{{ translate('Note') }} : {{ translate('Total_bill_has_been_updated_after_the_edits') }}.</td>
                                        </tr>
                                    @endif
                                    @if($order['payment_method'] == 'cash_on_delivery' && $order['bring_change_amount'] > 0)
                                        <tr>
                                            <td colspan="2" class="note text-left mb-3">
                                                <span>* {{ translate('please_ensure_the_deliveryman_has') }} </span>
                                                <span class="fw-semibold">{{ amountWithCode(amount: $order['bring_change_amount'], currencyCode: $order['bring_change_amount_currency']) }}</span>
                                                <span> {{ translate('in_change_ready_for_the_customer') }}</span>
                                            </td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td class="px-2 pt-1 pb-1 text-left">{{ translate('Total_Item_Price') }}</td>
                                        <td class="px-2 pt-1 pb-1 text-right">
                                            <span class="text-dark">{{ webCurrencyConverter(amount: $orderTotalPriceSummary['itemPrice']) }}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1 text-left">{{ translate('Item_Discount') }}</td>
                                        <td class="px-2 pt-1 pb-1 text-right">
                                            <span class="text-dark"><bdo dir="ltr">-</bdo>{{ webCurrencyConverter(amount: $orderTotalPriceSummary['itemDiscount']) }}</span>
                                        </td>
                                    </tr>
                                    @if ($order->order_type != 'default_type')
                                        <tr>
                                            <td class="px-2 pt-1 pb-1 text-left">{{ translate('extra_Discount') }}</td>
                                            <td class="px-2 pt-1 pb-1 text-right">
                                                <span class="text-dark"><bdo dir="ltr">-</bdo>{{ webCurrencyConverter(amount: $orderTotalPriceSummary['extraDiscount']) }}</span>
                                            </td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td class="px-2 pt-1 pb-1 text-left">{{ translate('Subtotal') }}</td>
                                        <td class="px-2 pt-1 pb-1 text-right">
                                            <span class="text-dark">{{ webCurrencyConverter(amount: $orderTotalPriceSummary['subTotal']) }}</span>
                                        </td>
                                    </tr>
                                    @if($order->order_type == 'default_type' && $order?->is_shipping_free != 1)
                                        <tr>
                                            <td class="px-2 pt-1 pb-1 text-left">{{ translate('shipping_Fee') }}</td>
                                            <td class="px-2 pt-1 pb-1 text-right">
                                                <span class="text-dark">{{ webCurrencyConverter(amount: $orderTotalPriceSummary['shippingTotal']) }}</span>
                                            </td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td class="px-2 pt-1 pb-1 text-left">{{ translate('Coupon_discount') }}</td>
                                        <td class="px-2 pt-1 pb-1 text-right">
                                            <span class="text-dark"><bdo dir="ltr">-</bdo>{{ webCurrencyConverter(amount: $orderTotalPriceSummary['couponDiscount']) }}</span>
                                        </td>
                                    </tr>
                                    @if($orderTotalPriceSummary['referAndEarnDiscount'] > 0)
                                        <tr>
                                            <td class="px-2 pt-1 pb-1 text-left">{{ translate('referral_discount') }}</td>
                                            <td class="px-2 pt-1 pb-1 text-right">
                                                <span class="text-dark"><bdo dir="ltr">-</bdo>{{ webCurrencyConverter(amount: $orderTotalPriceSummary['referAndEarnDiscount']) }}</span>
                                            </td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td class="px-2 pt-1 pb-1 text-left">{{ translate('Tax_fee') }}</td>
                                        <td class="px-2 pt-1 pb-1 text-right">
                                            <span class="text-dark">{{ webCurrencyConverter(amount: $orderTotalPriceSummary['taxTotal']) }}</span>
                                        </td>
                                    </tr>
                                    @include('partials.order._kept-tax-row', ['order' => $order])
                                    <tr>
                                        <td colspan="2" class="border-bottom px-2"></td>
                                    </tr>
                                    <tr>
                                        <td colspan="2" class="text-right">
                                            <table class="ml-auto w-100">
                                                <tbody>
                                                <tr class="invoice-total">
                                                    <td class="px-2 pt-1 pb-1 text-left">
                                                        <h5 class="m-0">{{ translate('Total') }}
                                                            <span class="fs-10 fw-medium">
                                                                {{ $orderTotalPriceSummary['tax_model'] == 'include' ? '('.translate('Tax_:_Inc.').')' : '' }}
                                                            </span>
                                                        </h5>
                                                    </td>
                                                    <td class="px-2 pt-1 pb-1 text-right">
                                                        <h5 class="m-0">{{ webCurrencyConverter(amount: $orderTotalPriceSummary['totalAmount']) }}</h5>
                                                    </td>
                                                </tr>
                                                @if($order['edited_status'] == 1 && $order?->latestEditHistory)
                                                    @if($order?->latestEditHistory?->order_due_amount > 0)
                                                        @if($order?->latestEditHistory?->order_due_payment_status == 'paid')
                                                            <tr>
                                                                <td class="px-2 pt-1 pb-1 text-left">
                                                                    <h5 class="m-0">
                                                                        {{ translate('Paid_Amount') }}
                                                                    </h5>
                                                                </td>
                                                                <td class="px-2 pt-1 pb-1 text-right">
                                                                    <h5 class="m-0">
                                                                        {{ webCurrencyConverter(
                                                                            amount: $order?->latestEditHistory?->order_amount
                                                                                - $order?->latestEditHistory?->order_due_amount
                                                                        ) }}
                                                                    </h5>
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <td class="px-2 pt-1 pb-1 text-left">
                                                                    <h5 class="m-0">
                                                                        {{ translate('Due_Amount_Paid_By') }}
                                                                        <span>
                                                                        ({{ ucwords(translateIfKnown(str_replace('_',' ',$order?->latestEditHistory?->order_due_payment_method))) }})
                                                                    </span>
                                                                    </h5>
                                                                </td>
                                                                <td class="px-2 pt-1 pb-1 text-right">
                                                                    <h5 class="m-0">
                                                                        {{ webCurrencyConverter(
                                                                            amount: $order?->latestEditHistory?->order_due_amount
                                                                        ) }}
                                                                    </h5>
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <td class="px-2 pt-1 pb-1 text-left">
                                                                    <h5 class="m-0">
                                                                        {{ translate('Total_Paid_Amount') }}
                                                                    </h5>
                                                                </td>
                                                                <td class="px-2 pt-1 pb-1 text-right">
                                                                    <h5 class="m-0">
                                                                        {{ webCurrencyConverter(
                                                                            amount: $order?->latestEditHistory?->order_amount
                                                                        ) }}
                                                                    </h5>
                                                                </td>
                                                            </tr>
                                                        @else
                                                            <tr>
                                                                <td class="px-2 pt-1 pb-1 text-left">
                                                                    <h5 class="m-0">
                                                                        {{ translate('Due_Amount') }}
                                                                        <span class="text-danger">
                                                                        ({{ translate($order?->latestEditHistory?->order_due_payment_status) }})
                                                                    </span>
                                                                    </h5>
                                                                </td>
                                                                <td class="px-2 pt-1 pb-1 text-right">
                                                                    <h5 class="m-0">
                                                                        {{ webCurrencyConverter(
                                                                            amount: $order?->latestEditHistory?->order_due_amount
                                                                        ) }}
                                                                    </h5>
                                                                </td>
                                                            </tr>
                                                        @endif
                                                    @endif


                                                    @if($order?->latestEditHistory?->order_return_amount > 0)
                                                        @if($order?->latestEditHistory?->order_return_payment_status == 'returned')
                                                            <tr>
                                                                <td class="px-2 pt-1 pb-1 text-left">
                                                                    <h5 class="m-0">
                                                                        {{ translate('Paid_Amount') }}
                                                                    </h5>
                                                                </td>
                                                                <td class="px-2 pt-1 pb-1 text-right">
                                                                    <h5 class="m-0">
                                                                        {{ webCurrencyConverter(
                                                                            amount: $order?->latestEditHistory?->order_amount
                                                                                + $order?->latestEditHistory?->order_return_amount
                                                                        ) }}
                                                                    </h5>
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <td class="px-2 pt-1 pb-1 text-left">
                                                                    <h5 class="m-0">
                                                                        {{ translate('Returned_By') }}
                                                                        <span>
                                                                        ({{ ucwords(translateIfKnown(str_replace('_',' ',$order?->latestEditHistory?->order_return_payment_method))) }})
                                                                    </span>
                                                                    </h5>
                                                                </td>
                                                                <td class="px-2 pt-1 pb-1 text-right">
                                                                    <h5 class="m-0">
                                                                        {{ webCurrencyConverter(
                                                                            amount: $order?->latestEditHistory?->order_return_amount
                                                                        ) }}
                                                                    </h5>
                                                                </td>
                                                            </tr>
                                                        @else
                                                            <tr>
                                                                <td class="px-2 pt-1 pb-1 text-left">
                                                                    <h5 class="m-0">
                                                                        {{ translate('Amount_To_Return') }}
                                                                        <span class="text-danger">
                                                                        ({{ translate($order?->latestEditHistory?->order_return_payment_status) }})
                                                                    </span>
                                                                    </h5>
                                                                </td>
                                                                <td class="px-2 pt-1 pb-1 text-right">
                                                                    <h5 class="m-0">
                                                                        {{ webCurrencyConverter(
                                                                            amount: $order?->latestEditHistory?->order_return_amount
                                                                        ) }}
                                                                    </h5>
                                                                </td>
                                                            </tr>
                                                        @endif
                                                    @endif
                                                @endif


                                                @if ($order->order_type == 'POS' || $order->order_type == 'pos')
                                                    <tr>
                                                        <td class="px-2 pt-1 pb-1 text-left">
                                                            <p class="m-0 text-dark">{{ translate('Paid_Amount') }}</p>
                                                        </td>
                                                        <td class="px-2 pt-1 pb-1 text-right">
                                                            <p class="m-0 text-dark">{{ webCurrencyConverter(amount: $orderTotalPriceSummary['paidAmount']) }}</p>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="px-2 pt-1 pb-1 text-left">
                                                            <h5 class="m-0">{{ translate('change_amount') }}</h5>
                                                        </td>
                                                        <td class="px-2 pt-1 pb-1 text-right">
                                                            <h5 class="m-0">{{ webCurrencyConverter(amount: $orderTotalPriceSummary['changeAmount']) }}</h5>
                                                        </td>
                                                    </tr>
                                                @endif
                                                </tbody>
                                            </table>
                                        </td>
                                    </tr>
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
            </tbody>
        </table>
    </div>
    <div class="invoice-end-note">
        <table class="table mt-3">
            <tbody>
            <tr>
                <td class="border-dashed-top p-2"></td>
            </tr>
            <tr>
                <td class="text-center">
                    <h5 class="fw-normal m-0">{{ translate('thanks_for_the_purchase') }}</h5>
                </td>
            </tr>
            @if(isset($invoiceSettings['terms_and_condition']))
                <tr>
                    <td colspan="2" class="p-2"></td>
                </tr>
                <tr>
                    <td class="border-dashed-top p-2"></td>
                </tr>
                <tr>
                    <td class="px-2 pt-2">
                        <h5 class="m-0">{{ translate('terms_&_Conditions') }}</h5>
                        <p class="m-0">{{$invoiceSettings['terms_and_condition']}}</p>
                    </td>
                </tr>
            @endif
            </tbody>
        </table>
    </div>
</div>
@include('partials.invoice._credit-notes')
</body>
</html>
