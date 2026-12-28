@use('App\Services\Storefront\CouponCountry')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('store_Name') => ($data['vendor'] ?? null)?->shop?->name,
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('coupon_list')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}    </td>
        <td> {{translate('coupon_title')}}</td>
        <td> {{translate('coupon_Code')}}</td>
        <td> {{translate('coupon_type')}}</td>
        <td> {{translate('number_of_Uses')}}</td>
        <td> {{translate('limit_for_same_user')}}</td>
        <td> {{translate('min_Purchase_Amount')}}</td>
        <td> {{translate('max_discount_Amount')}}</td>
        <td> {{translate('discount_Type')}}</td>
        <td> {{translate('discount_Amount')}}</td>
        <td> {{translate('coupon_bearer')}}</td>
        <td> {{translate('Start_Date')}}</td>
        <td> {{translate('End_Date')}}</td>
    </tr>
    @foreach ($data['coupon'] as $key=>$item)
        <tr>
            <td> {{++$key}}    </td>
            <td> {{ucwords($item['title'])}}    </td>
            <td> {{$item['code']}}    </td>
            <td> {{translate($item['coupon_type'])}}</td>
            <td> {{ $item['order_count'] }}    </td>
            <td> {{ $item['limit']==0 ? translate('N/A') : $item['limit'] }}    </td>
            <td> {{ CouponCountry::inMoneyOf(coupon: $item, callback: fn () => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $item['min_purchase'] ?? 0))) }}    </td>
            <td> {{ $item['discount_type'] == 'percentage' ? CouponCountry::inMoneyOf(coupon: $item, callback: fn () => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $item['max_discount'] ?? 0))) : translate('N/A') }}    </td>
            <td> {{ translate($item['discount_type']) }} </td>
            <td> {{ $item['discount_type'] == 'percentage' ? ( $item['discount'] ."%" ):  CouponCountry::inMoneyOf(coupon: $item, callback: fn () => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $item['discount'] ?? 0)))  }}    </td>
            <td> {{ \App\Services\CouponService::whoPaysInWords(coupon: $item) }}    </td>
            <td> {{date('d M, y',strtotime($item['start_date']))}}    </td>
            <td> {{date('d M, y',strtotime($item['expire_date']))}}    </td>
        </tr>
    @endforeach
    </thead>
</table>
