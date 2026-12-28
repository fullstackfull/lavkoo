{{-- The one question of the form: which product, and with which picture. $mostDemandedProduct is null while a new one is made. --}}
@php $picture = $mostDemandedProduct ? getStorageImages(path: $mostDemandedProduct->banner_full_url, type: 'backend-basic') : null; @endphp
<x-k.part :title="translate('which_product_is_it')">
    <x-k.field :label="translate('products')" for="product_id" required>
        <select class="custom-select" name="product_id" id="product_id">
            <option value="" disabled selected>{{ translate('select_Product') }}</option>
            @foreach ($products as $key => $product)
                <option value="{{ $product->id }}" {{ $mostDemandedProduct?->product_id == $product->id ? 'selected' : '' }}>{{ $product['name'] }}</option>
            @endforeach
        </select>
    </x-k.field>
</x-k.part>
<x-k.part :title="translate('its_picture')" :lead="translate('one_wide_picture_that_shows_only_this_product')">
    <x-k.drop class="upload-file" shape="4 / 1" :src="$picture">
        <input type="file" data-picture="most_demanded" name="image" id="banner-image" class="upload-file__input single_file_input" accept=".webp, .jpg, .png, .jpeg, .gif">
    </x-k.drop>
    <x-media-guide for="most_demanded" />
</x-k.part>
