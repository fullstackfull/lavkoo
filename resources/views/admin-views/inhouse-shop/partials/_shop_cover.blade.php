<x-k.field :label="translate('shop_cover_image')" for="shop-cover" required>
    <x-k.drop shape="8/3" for="shop-cover" :src="getStorageImages(path: getInHouseShopConfig(key: 'banner_full_url'), type: 'shop')">
        <input type="file" id="shop-cover" data-picture="vendor_cover" name="shop_banner" class="upload-file__input single_file_input"
                data-required-msg="{{ translate('shop_cover_image_field_is_required')}}"
               accept="{{getFileUploadFormats(skip: '.svg,.gif')}}"
               data-max-size="{{ getFileUploadMaxSize() }}"
            {{ getInHouseShopConfig(key: 'banner_full_url') ? '' : 'required' }}>
    </x-k.drop>
    <x-media-guide for="vendor_cover" />
</x-k.field>
