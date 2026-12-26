@use('App\Services\Reports\WalletBonusReport')
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      dir="{{ session('direction') ?? 'ltr' }}">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ translate('wallet_bonus') }}</title>
    <meta http-equiv="Content-Type" content="text/html;"/>
    <meta charset="UTF-8">

    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/google-fonts.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/admin/order-transaction.css') }}">
</head>

<body>
<table class="content-position">
    <tr>
        <td>
            <table class="bs-0">
                <tr>
                    <th class="h3 p-0 text-left">
                        {{ translate('wallet_bonus') }}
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
                        <b class="bold black">{{translate('date')}}</b> : {{ date('F d, Y') }} <span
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
                        <span class="bold black p-0 text-left">{{translate('duration')}}</span> :
                        <span class="p-0 p-3 text-capitalize">{{ $filters['period'] === 'custom_date' ? $filters['from']?->format('Y-m-d') . ' - ' . $filters['to']?->format('Y-m-d') : WalletBonusReport::periods()[$filters['period']] }}</span>
                    </td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td class="p-0 text-left">
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
<table class="bs-0 __product-table inter">
                <tbody>
                <tr>
                    <td style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('SL') }}</td>
                    <td style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('transaction_date') }}</td>
                    <td style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('Customer_Name') }}</td>
                    <td style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('payment_method') }}</td>
                    <td class="text-right" style="background-color: #0177CD !important; color: white; font-weight: bold">{{ translate('bonus_amount') }}</td>
                </tr>
                @foreach ($bonuses as $place => $bonus)
                    <tr>
                        <td>{{ $place + 1 }}</td>
                        <td><bdo dir="ltr">{{ $bonus->created_at?->format('Y-m-d H:i') }}</bdo></td>
                        <td>{{ $bonus->user ? $bonus->user->f_name . ' ' . $bonus->user->l_name : translate('not_found') }}</td>
                        <td>{{ $bonus->payment_method ? translateIfKnown(str_replace('_', ' ', $bonus->payment_method)) : '—' }}</td>
                        <td class="text-right">{{ walletBalanceMoney(movement: $bonus, amount: $bonus->admin_bonus) }}</td>
                    </tr>
                @endforeach
                @if ($bonuses->isEmpty())
                    <tr>
                        <td colspan="5" class="text-center">{{ translate('no_wallet_bonus_was_given_in_this_period') }}</td>
                    </tr>
                @endif
                @foreach ($totals as $total)
                    <tr>
                        <td colspan="4" class="bold black">{{ translate('total') }} ({{ orderCurrencyCode(order: $total) }})</td>
                        <td class="text-right bold black">{{ orderMoney(order: $total, amount: $total['bonus']) }}</td>
                    </tr>
                @endforeach
                </tbody>
</table>
<br><br>
<table class="">
    <tr>
        <th class="content-position-y bg-light py-4 footer">
            <div class="d-flex justify-content-center gap-2">
                <div class="mb-2">
                    <i class="fa fa-phone"></i>
                    {{translate('phone')}}
                    : {{ getWebConfig(name: 'company_phone') }}
                </div>
                <div class="mb-2">
                    <i class="fa fa-envelope" aria-hidden="true"></i>
                    {{translate('email')}}
                    : {{ getWebConfig(name: 'company_email') }}
                </div>
            </div>
            <div class="mb-2">
                {{url('/')}}
            </div>
            <div>
                {{translate('all_copy_right_reserved_©_'.date('Y').'_').getWebConfig(name: 'company_name')}}
            </div>
        </th>
    </tr>
</table>
</body>
</html>
