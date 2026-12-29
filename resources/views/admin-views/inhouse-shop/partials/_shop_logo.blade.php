<x-k.field :label="translate('Shop_Logo')" for="shop-logo" required>
    <x-k.drop shape="1/1" for="shop-logo" :src="getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop')" class="k-front__picture-logo">
        <input type="file" id="shop-logo" data-picture="vendor_avatar" name="image" class="upload-file__input single_file_input" data-required-msg="{{ translate('shop_logo_field_is_required')}}"
               accept="{{getFileUploadFormats(skip: '.svg,.gif')}}"
               data-max-size="{{ getFileUploadMaxSize() }}"  {{ getInHouseShopConfig(key: 'image_full_url') ? '' : 'required' }}>
    </x-k.drop>
    <x-media-guide for="vendor_avatar" />
</x-k.field>
