@extends('layouts.vendor.app')

@section('title', translate('shop_Edit'))

@section('content')
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('edit_Shop')" :subtitle="translate('write_and_change_the_pictures_right_where_customers_see_them')" :back="route('vendor.shop.index')" :backLabel="translate('Back_to_Shop_Settings')" />

        <form action="{{ route('vendor.shop.update', [$shop->id]) }}" method="post" class="form-advance-validation non-ajax-form-validate" novalidate="novalidate" enctype="multipart/form-data" data-k-bench>
            @csrf
            <div class="k-meets is-worked-on">
                <div class="k-meets__cover" id="shop-cover">
                    <x-k.drop shape="8/3" :src="getStorageImages(path: $shop->banner_full_url, type: 'backend-banner')" :alt="translate('Shop_cover_image')">
                        <input type="file" data-picture="vendor_cover" name="banner" data-max-size="{{ getFileUploadMaxSize() }}"
                               class="upload-file__input single_file_input" aria-label="{{ translate('change_the_cover') }}"
                               accept="{{ getFileUploadFormats(skip: '.svg') }}" {{ empty(getStorageImages(path: $shop->banner_full_url, type: 'backend-banner')) ? 'required' : '' }}>
                    </x-k.drop>
                    <span class="k-meets__change" aria-hidden="true"><x-k.icon name="camera" :size="17" /><span>{{ translate('change_the_cover') }}</span></span>
                </div>
                <div class="k-meets__face" id="shop-logo">
                    <x-k.drop shape="100/118" :src="getStorageImages(path: $shop->image_full_url, type: 'backend-basic')" :alt="translate('Shop_Logo')">
                        <input type="file" data-picture="vendor_avatar" name="image" class="upload-file__input single_file_input" data-max-size="{{ getFileUploadMaxSize() }}"
                               aria-label="{{ translate('change_the_picture_of_the_shop') }}"
                               accept="{{ getFileUploadFormats(skip: '.svg') }}" {{ empty(getStorageImages(path: $shop->image_full_url, type: 'backend-basic')) ? 'required' : '' }}>
                    </x-k.drop>
                    <i aria-hidden="true"><x-k.icon name="camera" :size="17" /></i>
                </div>
                <div class="k-meets__who">
                    <x-k.field :label="translate('shop_name')" for="name" required>
                        <input type="text" name="name" value="{{ $shop->name }}" data-required-msg="{{ translate('shop_name_is_required') }}" class="form-control" id="name" dir="auto" maxlength="255" autocomplete="off" required>
                    </x-k.field>
                </div>
            </div>

            <div class="k-reach">
                <div class="k-reach__asks">
                    <h2>{{ translate('how_the_shop_is_reached') }}</h2>
                    <x-k.field :label="translate('phone_number')" for="company_phone" required>
                        <input class="form-control" type="tel" name="company_phone" id="company_phone" data-required-msg="{{ translate('contact_number_is_required') }}"
                               value="{{ $shop->contact ?? old('phone') }}" placeholder="{{ translate('enter_phone_number') }}" required>
                    </x-k.field>
                    <x-k.field :label="translate('address')" for="address" required>
                        <textarea rows="2" name="address" class="form-control" id="address" dir="auto" required data-required-msg="{{ translate('address_is_required') }}">{{ $shop->address }}</textarea>
                    </x-k.field>
                </div>
                <div class="k-sent" aria-hidden="true">
                    <p>{{ translate('from') }}</p>
                    <b data-k-mirror="name" dir="auto">{{ $shop->name }}</b>
                    <span data-k-mirror="address" dir="auto">{{ $shop->address }}</span>
                    <x-k.scene name="parcel" :height="92" />
                </div>
                <div class="k-reach__fits">
                    <h2>{{ translate('Logo_and_Cover') }}</h2>
                    <div><b>{{ translate('Shop_Logo') }}</b><x-media-guide for="vendor_avatar" /></div>
                    <div><b>{{ translate('Shop_cover_image') }}</b><x-media-guide for="vendor_cover" /></div>
                </div>
            </div>

            <x-k.save>
                <x-k.button type="reset">{{ translate('Reset') }}</x-k.button>
                <x-k.button type="submit" variant="primary">{{ translate('Save_Information') }}</x-k.button>
            </x-k.save>
        </form>
    </div>
@endsection
