@foreach ($filterBrands as $productBrand)
    <label class="k-answer"><input type="checkbox" name="filter_brand_ids[]" id="productBrandId{{ $productBrand['id'] }}" value="{{ $productBrand['id'] }}" {{ in_array($productBrand['id'], $oldBrands) ? 'checked' : '' }}><span>{{ $productBrand['defaultname'] }}</span></label>
@endforeach
