{{-- For whom the report is read: all, the shop of the platform, or one vendor. Whoever is chosen is asked for at once. With named => 'shop' the vendors go by the names of their shops; ownShop is the word the address has for the shop of the platform, false where it is not a choice. --}}
@props(['named' => null, 'ownShop' => 'inhouse'])
<label class="k-who" data-k-who>
    <span class="visually-hidden">{{ translate('select_Seller') }}</span>
    <select class="custom-select" name="seller_id" aria-label="{{ translate('select_Seller') }}">
        <option value="all" {{ in_array($seller_id, [null, 'all'], true) ? 'selected' : '' }}>{{ translate('all_vendors') }}</option>
        @if ($ownShop)
            <option value="{{ $ownShop }}" {{ $seller_id == $ownShop ? 'selected' : '' }}>{{ translate('in-House') }}</option>
        @endif
        @foreach ($sellers as $seller)
            <option value="{{ $seller['id'] }}" {{ $seller_id == $seller['id'] ? 'selected' : '' }}>{{ $named === 'shop' ? ($seller?->shop?->name ?? translate('shop_not_found')) : $seller['f_name'] . ' ' . $seller['l_name'] }}</option>
        @endforeach
    </select>
</label>
