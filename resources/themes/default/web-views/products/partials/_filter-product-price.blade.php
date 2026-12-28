@use('App\Services\Storefront\StorefrontCurrency')
@php
    // A storefront that trades in its own currency (GCC-05) signs these bounds with its own sign, whatever a visitor picked on
    // another market. Everywhere else this field prints what it prints today, which on a cold session is no sign at all.
    $priceFilterSign = app(StorefrontCurrency::class)->symbolInForce() ?? session('currency_symbol');
    $priceFilterSign = filled($priceFilterSign) ? $priceFilterSign . "\u{A0}" : '';
    $__most = getProductMaxUnitPriceRange(type: 'web');
@endphp
<fieldset class="lk-narrow__part lk-between">
    <legend>{{ translate('price') }}</legend>
    <div id="price_range_slider" class="lk-between__line" data-max-value="{{ $__most }}" data-min-value="0">
        <span class="slider-range" aria-hidden="true"></span>
        <input type="range" id="thumb_min" min="0" max="{{ $__most }}" step="1" value="{{ is_numeric(request('min_price')) ? request('min_price') : 0 }}" aria-label="{{ translate('Min') }}">
        <input type="range" id="thumb_max" min="0" max="{{ $__most }}" step="1" value="{{ is_numeric(request('max_price')) ? request('max_price') : $__most }}" aria-label="{{ translate('Max') }}">
    </div>
    <div class="lk-between__ends">
        <x-lk.field :label="translate('Min')" for="min_price"><input type="number" inputmode="decimal" step="any" min="0" id="min_price" name="min_price" value="{{ is_numeric(request('min_price')) ? request('min_price') : '' }}" placeholder="{{ $priceFilterSign }}{{ '0' }}"></x-lk.field>
        <x-lk.field :label="translate('Max')" for="max_price"><input type="number" inputmode="decimal" step="any" min="0" id="max_price" name="max_price" value="{{ is_numeric(request('max_price')) ? request('max_price') : '' }}" placeholder="{{ $priceFilterSign }}{{ getProductMaxUnitPriceRange(type: 'web') }}"></x-lk.field>
        <x-lk.button kind="round" icon="check" type="submit" class="action-search-products-by-price" :label="translate('apply')" />
    </div>
</fieldset>
