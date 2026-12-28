{{-- What a search engine and a chat show of the clearance page, in a drawer beside it. --}}
@php $sharedPicture = $clearanceConfig?->seo?->image_full_url['path'] ? getStorageImages(path: $clearanceConfig?->seo?->image_full_url['path'] ? $clearanceConfig?->seo?->image_full_url : '', type: 'backend-banner') : ''; @endphp
<form action="{{ route('admin.deal.clearance-sale.update-seo-meta') }}"
    method="POST" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate"
    enctype="multipart/form-data" novalidate="novalidate">
    @csrf
    <div class="offcanvas offcanvas-end" tabindex="-1" id="clearanceSaleMetaSetupOffcanvas"
         aria-labelledby="clearanceSaleMetaSetupOffcanvasLabel">
        <div class="offcanvas-header">
            <h3 class="mb-0" id="clearanceSaleMetaSetupOffcanvasLabel">{{ translate('when_somebody_searches_or_shares') }}</h3>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </div>
        <div class="offcanvas-body k-shared-in-a-drawer">
            <div class="k-field form-group">
                <label class="k-field__label" for="meta_title">{{ translate('title_in_the_search_results') }}</label>
                <input type="text" name="meta_title" class="form-control" id="meta_title" dir="auto" data-maxlength="50" value="{{ $clearanceConfig?->seo?->title ?? '' }}">
                <div class="d-flex justify-content-end"><x-k.room :most="50" /></div>
            </div>
            <div class="k-field form-group">
                <label class="k-field__label" for="meta_description">{{ translate('the_sentence_under_it') }}</label>
                <textarea rows="4" name="meta_description" id="meta_description" data-maxlength="160" class="form-control" dir="auto">{{ $clearanceConfig?->seo?->description ?? '' }}</textarea>
                <div class="d-flex justify-content-end"><x-k.room :most="160" /></div>
            </div>
            <div class="k-field">
                <span class="k-field__label">{{ translate('the_picture_when_it_is_shared') }}</span>
                <x-k.drop shape="1200 / 630" :src="$sharedPicture">
                    <input type="file" data-picture="social_sharing" name="meta_image" class="upload-file__input single_file_input" id="meta_image_input" aria-label="{{ translate('the_picture_when_it_is_shared') }}"
                           data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip:'.svg,.gif') }}">
                </x-k.drop>
                <x-media-guide for="social_sharing" />
            </div>
        </div>
        <div class="offcanvas-footer">
            <button type="reset" id="reset" class="btn btn-secondary flex-grow-1">{{ translate('reset') }}</button>
            <button type="submit" class="btn btn-primary flex-grow-1" @disabled(!$mayChangeTheSale)>{{ translate('update') }}</button>
        </div>
    </div>
</form>
