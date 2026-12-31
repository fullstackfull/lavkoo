{{-- A banner as four questions: where it hangs, which picture, where it leads and in which markets. A new one, or with $banner the one that is changed. --}}
@php
    use App\Services\BannerService;

    $banner ??= null;
    $goesTo = $banner['resource_type'] ?? 'product';
    $picture = $banner ? getStorageImages(path: $banner['photo_full_url'], type: 'banner') : null;
    $phonePicture = $banner && $banner['mobile_photo'] ? getStorageImages(path: $banner['mobile_photo_full_url'], type: 'banner') : null;
@endphp
<input type="hidden" id="id" name="id">
<x-k.part :title="translate('where_does_it_hang')" :lead="translate('touch_the_place_in_the_shop')">
    <span class="visually-hidden" id="banner_type_select-name">{{ translate('banner_type') }}</span>
    @include('admin-views.banner.partials._plan', ['as' => 'choose'])
    <div class="select-wrapper">
        <select class="form-select" name="banner_type" required id="banner_type_select" aria-label="{{ translate('banner_type') }}">
            <option value="" disabled>{{ translate('select_banner_type') }}</option>
            @foreach ($bannerTypes as $key => $name)
                <option value="{{ $key }}" @selected($banner ? $banner['banner_type'] == $key : $loop->first)>{{ $name }}</option>
            @endforeach
        </select>
    </div>
    <div class="k-fields k-layouts {{ in_array($banner['banner_type'] ?? null, BannerService::GRID_TYPES) ? '' : 'd-none' }}" id="banner_layout_group">
        <x-k.field class="is-whole" :label="translate('banner_layout')" for="banner-layout">
            <div class="k-layouts__ways" role="radiogroup" data-k-choose="banner-layout" aria-label="{{ translate('banner_layout') }}">
                @foreach (['full' => translate('full_width_row'), 'half' => translate('half_width_beside_another'), 'slider' => translate('inside_the_rotating_slider')] as $layout => $said)
                    <label class="k-layout is-{{ $layout }}"><input class="visually-hidden" type="radio" form="k-of-no-form" name="k-layout" value="{{ $layout }}"><i aria-hidden="true"><b></b><b></b></i><span>{{ $said }}</span></label>
                @endforeach
            </div>
            <div class="select-wrapper">
                <select class="form-select" name="layout" id="banner-layout">
                    <option value="full" @selected(($banner['layout'] ?? '') == 'full')>{{ translate('full_width_row') }}</option>
                    <option value="half" @selected(($banner['layout'] ?? '') == 'half')>{{ translate('half_width_beside_another') }}</option>
                    <option value="slider" @selected(($banner['layout'] ?? '') == 'slider')>{{ translate('inside_the_rotating_slider') }}</option>
                </select>
            </div>
        </x-k.field>
        <x-k.field :label="translate('priority')" for="banner-priority" :hint="translate('lower_numbers_come_first_in_the_grid')">
            <input type="number" name="priority" id="banner-priority" class="form-control k-short" min="0" placeholder="0" value="{{ $banner['priority'] ?? 0 }}">
        </x-k.field>
    </div>
</x-k.part>

<x-k.part :title="translate('which_picture')" :lead="translate('banner_Image_ratio_is_not_same_for_all_sections_in_website.') . ' ' . translate('please_review_the_ratio_before_upload')">
    <div class="k-pictures">
        <x-k.field :label="translate('banner_image')" for="banner" required>
            <x-k.drop class="upload-file k-pictures__wide" :shape="$banner ? $places->shapeOf(place: $banner['banner_type']) : '12 / 5'" :src="$picture">
                <input type="file" data-picture="main_banner" name="image" class="upload-file__input single_file_input" id="banner" accept="{{ getFileUploadFormats(skip: '.svg') }}"
                       data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('banner_image_is_required') }}" {{ $banner && !empty($picture) ? '' : 'required' }}>
            </x-k.drop>
            @include('admin-views.banner.partials._picture-guides', ['phone' => false])
        </x-k.field>
        <x-k.field :label="translate('mobile_app_image') . ' (' . translate('optional') . ')'" for="banner-mobile">
            <x-k.drop class="upload-file k-pictures__phone" shape="11 / 5" :src="$phonePicture">
                <input type="file" data-picture="main_banner_phone" name="mobile_image" class="upload-file__input single_file_input" id="banner-mobile" accept="{{ getFileUploadFormats(skip: '.svg') }}" data-max-size="{{ getFileUploadMaxSize() }}">
            </x-k.drop>
            @include('admin-views.banner.partials._picture-guides', ['phone' => true])
            <span class="k-field__hint">{{ translate('used_by_the_mobile_apps_where_a_wide_banner_would_crop_badly_on_a_phone') }}</span>
            @if ($banner && $banner['mobile_photo'])
                <label class="k-tick-line" for="remove-mobile-image">
                    <input class="form-check-input" type="checkbox" name="remove_mobile_image" value="1" id="remove-mobile-image">
                    {{ translate('remove_the_mobile_image_and_use_the_web_image') }}
                </label>
            @endif
        </x-k.field>
    </div>
</x-k.part>

<x-k.part :title="translate('what_is_written_on_the_picture')" :lead="translate('optional')">
    <div class="k-fields k-part__fields">
        <x-k.field class="is-whole" :label="translate('title')" for="banner-title">
            <input type="text" name="title" id="banner-title" class="form-control" dir="auto" maxlength="191" value="{{ old('title', $banner['title'] ?? '') }}">
        </x-k.field>
        <x-k.field :label="translate('a_second_line')" for="banner-sub-title">
            <input type="text" name="sub_title" id="banner-sub-title" class="form-control" dir="auto" maxlength="191" value="{{ old('sub_title', $banner['sub_title'] ?? '') }}">
        </x-k.field>
        <x-k.field :label="translate('button_text')" for="banner-button-text">
            <input type="text" name="button_text" id="banner-button-text" class="form-control" dir="auto" maxlength="191" value="{{ old('button_text', $banner['button_text'] ?? '') }}">
        </x-k.field>
        <x-k.in-other-languages :of="$banner" :fields="['title' => translate('title'), 'sub_title' => translate('a_second_line'), 'button_text' => translate('button_text')]" />
    </div>
</x-k.part>

<x-k.part :title="translate('where_does_it_lead')">
    <div class="k-fields k-part__fields">
        <x-k.field class="is-whole" id="banner_resource_type" :label="translate('it_opens')" for="banner-goes-to" required>
            <x-k.choose for="banner-goes-to" look="words" :label="translate('it_opens')">
                <x-k.choice value="product">{{ translate('product') }}</x-k.choice>
                <x-k.choice value="category">{{ translate('category') }}</x-k.choice>
                <x-k.choice value="shop">{{ translate('shop') }}</x-k.choice>
                <x-k.choice value="brand">{{ translate('brand') }}</x-k.choice>
                <x-k.choice value="custom">{{ translate('custom') }}</x-k.choice>
            </x-k.choose>
            <div class="select-wrapper">
                <select class="form-select action-display-data" name="resource_type" id="banner-goes-to" required>
                    <option value="" disabled>{{ translate('select_resource_type') }}</option>
                    <option value="product" {{ $goesTo == 'product' ? 'selected' : '' }}>{{ translate('product') }}</option>
                    <option value="category" {{ $goesTo == 'category' ? 'selected' : '' }}>{{ translate('category') }}</option>
                    <option value="shop" {{ $goesTo == 'shop' ? 'selected' : '' }}>{{ translate('shop') }}</option>
                    <option value="brand" {{ $goesTo == 'brand' ? 'selected' : '' }}>{{ translate('brand') }}</option>
                    <option value="custom" {{ $goesTo == 'custom' ? 'selected' : '' }}>{{ translate('custom') }}</option>
                </select>
            </div>
            <p class="k-field__hint" data-k-only-one hidden>{{ translate('this_place_opens_the_page_it_hangs_on') }}</p>
        </x-k.field>
        <div class="k-field is-whole {{ $goesTo == 'product' ? '' : 'd--none' }}" id="resource-product">
            <label for="banner-product" class="k-field__label">{{ translate('product') }}</label>
            <select class="custom-select" name="product_id" id="banner-product" data-choices="products">
                @foreach ($products as $product)
                    <option value="{{ $product['id'] }}" @selected($banner && $banner['resource_id'] == $product['id'])>{{ $product['text'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="k-field is-whole {{ $goesTo == 'category' ? '' : 'd--none' }}" id="resource-category">
            <label for="banner-category" class="k-field__label">{{ translate('category') }}</label>
            <select class="custom-select" name="category_id" id="banner-category">
                @foreach ($categories as $category)
                    <option value="{{ $category['id'] }}" @selected($banner && $banner['resource_id'] == $category['id'])>{{ $category['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="k-field is-whole {{ $goesTo == 'shop' ? '' : 'd--none' }}" id="resource-shop">
            <label for="banner-shop" class="k-field__label">{{ translate('shop') }}</label>
            <select class="custom-select" name="shop_id" id="banner-shop">
                @foreach ($shops as $shop)
                    <option value="{{ $shop['id'] }}" @selected($banner && $banner['resource_id'] == $shop['id'])>{{ $shop['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="k-field is-whole {{ $goesTo == 'brand' ? '' : 'd--none' }}" id="resource-brand">
            <label for="banner-brand" class="k-field__label">{{ translate('brand') }}</label>
            <select class="custom-select" name="brand_id" id="banner-brand">
                @foreach ($brands as $brand)
                    <option value="{{ $brand['id'] }}" @selected($banner && $banner['resource_id'] == $brand['id'])>{{ $brand['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="k-field is-whole {{ $goesTo == 'custom' ? '' : 'd--none' }}" id="resource-custom-url">
            <label for="url" class="k-field__label">{{ translate('banner_URL') }}<span class="k-field__required" aria-hidden="true">*</span></label>
            <input type="url" name="url" class="form-control" id="url" dir="ltr" placeholder="{{ translate('Enter_url') }}" value="{{ $banner['url'] ?? '' }}">
        </div>
    </div>
</x-k.part>

@if (count($promotionMarkets->choices()) > 0)
    <x-k.part class="k-markets" data-k-markets :title="translate('in_which_markets')">
        <div class="k-part__fields">
            @include('admin-views.partials._promotion-markets-field', ['promotion' => $banner, 'fieldId' => 'banner-markets', 'boxClass' => 'k-field'])
        </div>
    </x-k.part>
@endif
