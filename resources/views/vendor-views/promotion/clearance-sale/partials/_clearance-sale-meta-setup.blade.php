{{-- What a search engine and a chat show of the clearance of this shop, in a drawer beside the window. --}}
<form action="{{ route('vendor.clearance-sale.update-seo-meta') }}"
      method="POST" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate"
      enctype="multipart/form-data" novalidate="novalidate">
    @csrf
    <div class="offcanvas-sidebar k-sheet k-asks clearanceSaleMetaSetupOffcanvas" id="offcanvasSetupGuide" data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="k-clearance-shared-name">
            <header class="offcanvas-header">
                <h2 id="k-clearance-shared-name">{{ translate('when_somebody_searches_or_shares') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <div class="offcanvas-body k-shared-in-a-drawer">
                <div class="k-field form-group">
                    <label class="k-field__label" for="meta_title">{{ translate('title_in_the_search_results') }}<span class="k-field__required" aria-hidden="true">*</span></label>
                    <input type="text" name="meta_title" class="form-control" id="meta_title" dir="auto" required
                           value="{{ $clearanceConfig?->seo?->title ?? '' }}">
                </div>
                <div class="k-field form-group">
                    <label class="k-field__label" for="meta_description">{{ translate('the_sentence_under_it') }}<span class="k-field__required" aria-hidden="true">*</span></label>
                    <textarea rows="4" name="meta_description" id="meta_description" class="form-control" dir="auto">{{ $clearanceConfig?->seo?->description ?? '' }}</textarea>
                </div>
                <div class="k-field">
                    <span class="k-field__label">{{ translate('the_picture_when_it_is_shared') }}</span>
                    <x-k.drop shape="1200 / 630" :src="$clearanceConfig?->seo?->image_full_url['path'] ? getStorageImages(path: $clearanceConfig?->seo?->image_full_url, type: 'backend-banner') : ''">
                        <input type="file" data-picture="social_sharing" name="meta_image" id="meta_image_input" aria-label="{{ translate('the_picture_when_it_is_shared') }}"
                               class="upload-file__input single_file_input" data-max-size="{{ getFileUploadMaxSize() }}"
                               accept="{{ getFileUploadFormats(skip: '.svg,.gif,.webp') }}">
                    </x-k.drop>
                    <x-media-guide for="social_sharing" />
                </div>
            </div>
            <footer class="offcanvas-footer k-asks__end">
                <button type="reset" id="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('update') }}</button>
            </footer>
        </div>
    </div>
</form>
