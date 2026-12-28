{{-- Whose product it is, and whether that shop can sell at this moment. Pass $product. --}}
@if($product->added_by == 'admin')
    <a href="{{ route('admin.business-settings.inhouse-shop') }}" dir="auto">{{ getInHouseShopConfig(key: 'name') }}</a>
    @if(checkVendorAbility(type: 'inhouse', status: 'temporary_close'))
        <em>{{ translate('temporary_closed') }}</em>
    @elseif(checkVendorAbility(type: 'inhouse', status: 'vacation_status'))
        <em>{{ translate('On_Vacation') }}</em>
    @endif
@elseif($product->added_by == 'seller' && $product?->seller?->shop)
    <a href="{{ route('admin.vendors.view', ['id' => $product?->seller->id]) }}" dir="auto">{{ $product?->seller?->shop->name }}</a>
    @if(checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $product?->seller?->shop))
        <em>{{ translate('temporary_closed') }}</em>
    @elseif(checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $product?->seller?->shop))
        <em>{{ translate('On_Vacation') }}</em>
    @endif
@else
    <span>{{ translate('shop_not_found') }}</span>
@endif
