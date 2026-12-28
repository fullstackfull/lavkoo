{{-- For whom the report is read: all, the shop of the platform, or one vendor. Whoever is chosen is asked for at once. With named => 'shop' the vendors go by the names of their shops. --}}
<label class="k-who" data-k-who>
    <span class="visually-hidden">{{ translate('select_Seller') }}</span>
    <select class="custom-select" name="seller_id" aria-label="{{ translate('select_Seller') }}">
        <option value="all" {{ $seller_id == 'all' ? 'selected' : '' }}>{{ translate('all_vendors') }}</option>
        <option value="inhouse" {{ $seller_id == 'inhouse' ? 'selected' : '' }}>{{ translate('in-House') }}</option>
        @foreach ($sellers as $seller)
            <option value="{{ $seller['id'] }}" {{ $seller_id == $seller['id'] ? 'selected' : '' }}>{{ ($named ?? null) === 'shop' ? ($seller?->shop?->name ?? '-') : $seller['f_name'] . ' ' . $seller['l_name'] }}</option>
        @endforeach
    </select>
</label>
