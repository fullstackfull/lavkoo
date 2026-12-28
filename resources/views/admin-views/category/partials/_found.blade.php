{{-- How the page of a category or a brand is found outside the shop. Pass $address (the word of the link), $about (category | brand) and $seo (null for a new one), and $is: what is changed, whose name the shop takes while no title is written. --}}
@php
    $is ??= null;
    $asked = [
        'category' => ['add_the_category_name_taglines_etc_here.', 'this_meta_title_will_be_seen_on_search_engine_results_pages_and_while_sharing_the_category_link_on_social_platforms', 'write_a_short_description_of_the_category', 'this_description_will_be_seen_on_search_engine_results_pages_and_while_sharing_the_category_link_on_social_platforms'],
        'brand' => ['add_the_brand_name_and_what_it_is_known_for', 'this_title_is_seen_in_search_results_and_when_the_link_of_the_brand_is_shared', 'write_one_or_two_sentences_about_the_brand', 'this_text_is_seen_in_search_results_and_when_the_link_of_the_brand_is_shared'],
    ][$about];
@endphp
<div class="k-tree-found k-tree-fields__wide" aria-hidden="true">
    <span class="k-tree-found__address" dir="ltr">{{ preg_replace('~^https?://~', '', url('/' . $address)) }}/{{ $is['slug'] ?? '…' }}</span>
    <strong data-k-mirror="meta_title" data-k-empty="{{ $is ? str_replace(':name', $is['defaultname'], translate('products_of_a_name')) : translate('title_in_search_results') }}" dir="auto"></strong>
    <span class="k-tree-found__text" data-k-mirror="meta_description" data-k-empty="{{ translate('text_below_the_title') }}" dir="auto"></span>
</div>
<x-k.field class="k-tree-fields__wide" :label="translate('title_in_search_results')" for="meta_title" :help="translate($asked[0]) . ' ' . translate($asked[1])">
    <x-slot:beside><x-k.room most="50" /></x-slot:beside>
    <input type="text" name="meta_title" id="meta_title" class="form-control" data-maxlength="50" dir="auto" value="{{ old('meta_title', $seo?->title) }}">
</x-k.field>
<x-k.field class="k-tree-fields__wide" :label="translate('text_below_the_title')" for="meta_description" :help="translate($asked[2]) . ' ' . translate($asked[3])">
    <x-slot:beside><x-k.room most="160" /></x-slot:beside>
    <textarea rows="3" name="meta_description" id="meta_description" class="form-control" data-maxlength="160" dir="auto" placeholder="{{ translate('one_or_two_sentences_that_make_people_open_the_page') }}">{{ old('meta_description', $seo?->description) }}</textarea>
</x-k.field>
<x-k.field class="k-tree-fields__wide k-tree-shared" :label="translate('the_picture_of_a_shared_link')" for="meta_image_input">
    <x-k.drop shape="1200/630" :src="$seo?->image_full_url['path'] ?? '' ? getStorageImages(path: $seo?->image_full_url, type: 'backend-banner') : ''" for="meta_image_input">
        <input type="file" data-picture="social_sharing" name="meta_image" id="meta_image_input" class="upload-file__input single_file_input" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}">
    </x-k.drop>
    <x-media-guide for="social_sharing" />
</x-k.field>
