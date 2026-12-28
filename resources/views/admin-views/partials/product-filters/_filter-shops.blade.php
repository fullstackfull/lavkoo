@foreach ($filterShops as $productShop)
    <label class="k-answer"><input type="checkbox" name="filter_shop_ids[]" id="productShopId{{ $productShop['id'] }}" value="{{ $productShop['id'] }}"><span>{{ $productShop['name'] }}</span></label>
@endforeach
