<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      dir="{{ session('direction') ?? 'ltr' }}">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ 'Order Transaction Statement - '.$duration }}</title>
    <meta http-equiv="Content-Type" content="text/html;"/>
    <meta charset="UTF-8">

    <link rel="stylesheet" href="{{dynamicAsset(path: 'public/assets/back-end/css/google-fonts.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor/order-transaction.css') }}">
</head>

<?php
    $companyLogo = getWebConfig(name: 'company_web_logo');
?>

<body>
<table class="content-position">
    <tr>
        <td>
            <table class="bs-0">
                <tr>
                    <th class="h3 p-0 text-left">
                        {{ translate('order_Transaction_Statement') }}
                    </th>
                    <th class="p-0 text-right">
                        @php($invoiceSettings = getWebConfig(name: 'invoice_settings'))
                        @if(isset($invoiceSettings['invoice_logo_status']) && $invoiceSettings['invoice_logo_status'] == 1)
                            @if(isset($invoiceSettings['invoice_logo_type']) && $invoiceSettings['invoice_logo_type'] == 'default')
                                <img height="40"
                                     src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo_png'), type:'backend-logo') }}"
                                     alt="" style="margin-bottom:5px;object-fit: contain">
                            @elseif(isset($invoiceSettings['invoice_logo_type']) && $invoiceSettings['invoice_logo_type'] == 'custom' && isset($invoiceSettings['image']))
                                <img height="40"
                                     src="{{ getStorageImages(path: imagePathProcessing(imageData:  $invoiceSettings['image'], path:'company'), type: 'backend-logo') }}"
                                     alt="" style="margin-bottom:5px;object-fit: contain">
                            @endif
                        @endif
                    </th>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td class="pt-0">
            <table class="bs-0">
                <tr>
                    <td class="p-0 text-left">
                        <b class="bold black">{{ translate('date') }}</b> : {{ date('F d, Y') }} <span
                                class="block h-5"></span>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<table class="content-position">
    <tr>
        <td class="pt-0">
            <table class="bs-0">
                <tr>
                    <td class="p-0 text-left">
                        <table>
                            <tr>
                                <th class="bold black p-0 text-left p-3">{{ translate('duration') }}</th>
                                <td class="p-0 p-3">: {{ $duration }}</td>
                            </tr>
                            <tr>
                                <th class="bold black p-0 text-left  p-3">{{ translate('vendor_Info') }}</th>
                                <td class="p-0 p-3">:
                                    {{ $seller_info }}
                                </td>
                            </tr>
                            <tr>
                                <th class="bold black p-0 text-left p-3">{{ translate('customer_Info') }}</th>
                                <td class="p-0 p-3">:
                                    {{ $customer_info }}
                                </td>
                            </tr>
                            <tr>
                                <th class="bold black p-0 text-left p-3">{{ translate('status') }}</th>
                                <td class="p-0 p-3">:
                                    {{ $status }}
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td class="p-0 text-left">
                        <table>
                            <tr>
                                <th class="bold black p-0 text-left">{{ translate('total_Order') }} </th>
                                <td class="p-0 p-3">:
                                    {{ $data['total_orders'] }}
                                </td>
                            </tr>
                            <tr>
                                <th class="bold black p-0 text-left">{{ translate('completed_Orders') }}</th>
                                <td class="p-0 p-3">:
                                    {{ $data['completed_order'] }}
                                </td>
                            </tr>
                            <tr>
                                <th class="bold black p-0 text-left">{{ translate('ongoing_Orders') }}</th>
                                <td class="p-0 p-3">:
                                    {{ $data['ongoing_order'] }}
                                </td>
                            </tr>
                            <tr>
                                <th class="bold black p-0 text-left">{{ translate('canceled_Orders') }}</th>
                                <td class="p-0 p-3">:
                                    {{ $data['canceled_order'] }}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td></td>
    </tr>
    @foreach($moneyBlocks as $block)
    <tr>
        <td class="pt-0">
            <table class="bs-0 __product-table inter">
                <tbody>
                <tr>
                    <td class="pl-0 pr-0 text-center"
                        style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('SL') }}</td>
                    <td style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('details') }}</td>
                    <td class="text-right"
                        style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('amount') }}</td>
                </tr>
                @if(count($moneyBlocks) > 1)
                <tr>
                    <td class="pl-0 pr-0"></td>
                    <td colspan="2" class="bold black">{{ translate('totals') }} &mdash; {{ orderCurrencyCode(order: $block) }}</td>
                </tr>
                @endif
                <tr>
                    <td class="text-center">1</td>
                    <td>{{ translate('total_Ordered_Product_Price') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_ordered_product_price']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">2</td>
                    <td>{{ translate('total_Product_Discount') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_product_discount']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">3</td>
                    <td>{{ translate('total_Coupon_Discount') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_coupon_discount']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">3</td>
                    <td>{{ translate('total_Referral_Discount') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_referral_discount']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">4</td>
                    <td>{{ translate('total_Discounted_Amount') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_discounted_amount']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">5</td>
                    <td>{{ translate('total') }} {{ translate('VAT/TAX') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_tax']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">6</td>
                    <td>{{ translate('total_Delivery_Charge') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_delivery_charge']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">6</td>
                    <td>{{ translate('total_Deliveryman_incentive') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_deliveryman_incentive']) }}
                    </td>
                </tr>
                <tr>
                    <td class="text-center">7</td>
                    <td>{{ translate('total_Order_Amount') }}</td>
                    <td class="text-right">
                        {{ orderMoney(order: $block, amount: $block['totals']['total_order_amount']) }}
                    </td>
                </tr>
                </tbody>
            </table>
        </td>
    </tr>
    @endforeach
</table>

<table class="content-position">
    <tr>
        <th class="text-left black bold"><b>{{ translate('additional') }} {{ translate('Information') }}</b></th>
        <th class="text-right black bold"><b>{{ translate('totals') }}</b></th>
    </tr>
    @foreach($moneyBlocks as $block)
    <tbody class="bs-0 __product-table inter add-info-border-top-bottom">
    @if(count($moneyBlocks) > 1)
    <tr>
        <td colspan="2" class="bold black">{{ translate('totals') }} &mdash; {{ orderCurrencyCode(order: $block) }}</td>
    </tr>
    @endif
    <tr>
        <td>
            {{ translate('admin_Discount') }}
        </td>
        <td class="text-right">
            {{ orderMoney(order: $block, amount: $block['totals']['total_admin_discount']) }}
        </td>
    </tr>
    <tr>
        <td>
            {{ translate('vendor_Discount') }}
        </td>
        <td class="text-right">
            {{ orderMoney(order: $block, amount: $block['totals']['total_vendor_discount']) }}
        </td>
    </tr>
    <tr>
        <td>
            {{ translate('admin_Commission') }}
        </td>
        <td class="text-right">
            {{ orderMoney(order: $block, amount: $block['totals']['total_admin_commission']) }}
        </td>
    </tr>
    <tr>
        <td>
            {{ translate('vendor_Net_Income') }}
        </td>
        <td class="text-right">
            {{ orderMoney(order: $block, amount: $block['totals']['total_vendor_net_income']) }}
        </td>
    </tr>
    </tbody>
    @endforeach
</table>
<br><br><br><br><br><br><br><br>
<table class="">
    <tr>
        <th class="content-position-y bg-light py-4 footer">
            <div class="d-flex justify-content-center gap-2">
                <div class="mb-2">
                    <i class="fa fa-phone"></i>
                    {{ translate('phone') }}
                    : {{ $company_phone }}
                </div>
                <div class="mb-2">
                    <i class="fa fa-envelope" aria-hidden="true"></i>
                    {{ translate('email') }}
                    : {{ $company_email }}
                </div>
            </div>
            <div class="mb-2">
                {{url('/') }}
            </div>
            <div>
                {{ translate('all_copy_right_reserved_©_'.date('Y').'_').$company_name}}
            </div>
        </th>
    </tr>
</table>
</body>
</html>
