{{-- What a search engine and a chat show of the deal's page, and how that looks. Pass $deal, null for a new one. --}}
@php $sharedPicture = $deal?->seo?->image_full_url['path'] ? getStorageImages(path: $deal?->seo?->image_full_url['path'] ? $deal?->seo?->image_full_url : '', type: 'backend-banner') : ''; @endphp
<x-k.part :title="translate('when_somebody_searches_or_shares')" :lead="translate('what_is_left_empty_is_taken_from_the_deal_or_the_shop')">
    <div class="k-part__fields k-shared">
        <div class="k-shared__words">
            <div class="k-field form-group">
                <label class="k-field__label" for="meta_title">{{ translate('title_in_the_search_results') }}</label>
                <input type="text" name="meta_title" id="meta_title" class="form-control" dir="auto" data-maxlength="50" value="{{ $deal?->seo?->title ?? '' }}">
                <div class="d-flex justify-content-end"><x-k.room :most="50" /></div>
            </div>
            <div class="k-field form-group">
                <label class="k-field__label" for="meta_description">{{ translate('the_sentence_under_it') }}</label>
                <textarea rows="3" name="meta_description" id="meta_description" class="form-control" dir="auto" data-maxlength="160">{{ $deal?->seo?->description ?? '' }}</textarea>
                <div class="d-flex justify-content-end"><x-k.room :most="160" /></div>
            </div>
        </div>
        <div class="k-field">
            <span class="k-field__label">{{ translate('the_picture_when_it_is_shared') }}</span>
            <x-k.drop shape="1200 / 630" :src="$sharedPicture">
                <input type="file" data-picture="social_sharing" name="meta_image" class="upload-file__input single_file_input" aria-label="{{ translate('the_picture_when_it_is_shared') }}" data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('Meta_image_is_required') }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}">
            </x-k.drop>
            <x-media-guide for="social_sharing" />
        </div>
    </div>
</x-k.part>
