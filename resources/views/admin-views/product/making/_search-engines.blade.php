{{-- How it is found outside the shop: the line a search engine writes, the picture a shared link carries, and what the engines may do with the page. --}}
@php
    $product ??= null;
    $seo = $product?->seoInfo;
    $picture = $product ? getStorageImages(path: $seo?->image_full_url['path'] ? $seo?->image_full_url : $product->meta_image_full_url, type: 'backend-banner') : '';
    $about = translate($product && $product['added_by'] != 'admin' ? 'write_a_short_description_of_this_shop_product.' : 'write_a_short_description_of_the_InHouse_shops_product.')
        . ' ' . translate('this_description_will_be_seen_on_search_engine_results_pages_and_while_sharing_the_products_link_on_social_platforms');
@endphp
<x-k.part class="seo_wrapper" :title="translate('search_engines')" :lead="translate('the_title_text_and_picture_for_those_who_search_or_receive_the_link')">
    <x-slot:beside><x-k.writes class="seo_section_auto_fill" id="seo_section_auto_fill" :asks="route('admin.product.seo-section-auto-fill')" /></x-slot:beside>
    <div class="outline-wrapper"><div class="bg-animate k-making__fields">
        <div class="k-found" aria-label="{{ translate('how_it_is_found') }}">
            <span class="k-found__address" dir="ltr">{{ preg_replace('~^https?://~', '', url('/product')) }}/…</span>
            <strong class="k-found__title" data-k-mirror="meta_title" data-k-empty="{{ $product['name'] ?? translate('title_in_search_results') }}" dir="auto"></strong>
            <span class="k-found__text" data-k-mirror="meta_description" data-k-empty="{{ translate('text_below_the_title') }}" dir="auto"></span>
        </div>
        <x-k.field :label="translate('title_in_search_results')" for="meta_title" :help="translate('add_the_products_title_name_taglines_etc_here') . ' ' . translate('this_title_will_be_seen_on_Search_Engine_Results_Pages_and_while_sharing_the_products_link_on_social_platforms')">
            <x-slot:beside><x-k.room most="100" /></x-slot:beside>
            <input type="text" name="meta_title" id="meta_title" data-maxlength="100" value="{{ $seo?->title ?? $product?->meta_title }}" placeholder="{{ translate('ex') }}: {{ translate('new_Product') }}" class="form-control" dir="auto">
        </x-k.field>
        <x-k.field :label="translate('text_below_the_title')" for="meta_description" :help="$about">
            <x-slot:beside><x-k.room most="160" /></x-slot:beside>
            <textarea rows="3" name="meta_description" id="meta_description" data-maxlength="160" class="form-control" placeholder="{{ translate('one_or_two_sentences_that_make_people_open_the_page') }}" dir="auto">{{ $seo?->description ?? $product?->meta_description }}</textarea>
        </x-k.field>
        <x-k.field class="k-found__picture" :label="translate('the_picture_of_a_shared_link')" for="meta_image_input">
            <x-k.drop shape="2/1" :src="$picture" for="meta_image_input">
                <input type="file" data-picture="social_sharing" name="meta_image" id="meta_image_input" class="upload-file__input single_file_input" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-max-size="{{ getFileUploadMaxSize() }}">
            </x-k.drop>
            <x-media-guide for="social_sharing" />
        </x-k.field>
        @include('admin-views.product.partials._seo-section', ['seo' => $seo])
    </div></div>
</x-k.part>
