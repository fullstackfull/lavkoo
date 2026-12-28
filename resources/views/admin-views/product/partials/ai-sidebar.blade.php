{{-- The writing help from nothing: a photograph or a few words, and the form is filled from them. Every step of it is a page of this window. --}}
@if(getActiveAIProviderConfigCache())
<div class="modal fade k-dialog k-writer" id="aiAssistantModal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="modalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            <header class="k-dialog__head">
                <h2 id="modalTitle">{{ translate('AI_Assistant') }}</h2>
                <p>{{ translate('it_fills_the_form_and_you_read_it_before_you_save') }}</p>
            </header>
            <div class="modal-body">
                <div id="mainAiContent" class="ai-modal-content k-writer__ways" style="display: none;">
                    <button type="button" class="ai-action-btn" data-action="upload"><x-k.icon name="image" :size="24" /><b>{{ translate('Upload_Image') }}</b><span>{{ translate('it_looks_at_the_photograph_of_the_product') }}</span></button>
                    <button type="button" class="ai-action-btn" data-action="title"><x-k.icon name="text" :size="24" /><b>{{ translate('Generate_Product_Name') }}</b><span>{{ translate('it_suggests_names_from_a_few_words') }}</span></button>
                </div>

                <div id="uploadImageContent" class="ai-modal-content" style="display: none;">
                    <label class="k-writer__photo upload-zone" id="chooseImageBtn">
                        <input type="file" data-picture="picture_to_describe" id="aiImageUpload" class="image-compressor visually-hidden" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}">
                        <input type="file" data-picture="picture_to_describe" id="aiImageUploadOriginal" class="d-none" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}">
                        <span class="text-box"><x-k.icon name="image" :size="26" /><b>{{ translate('choose_a_picture') }}</b><span>{{ translate('or_drop_it_here') }}</span></span>
                        <span id="imagePreview" style="display: none;"><img id="previewImg" src="" alt="{{ translate('Preview') }}"></span>
                    </label>
                    <button type="button" class="k-round k-round--small remove_image_btn k-writer__drop" id="removeImageBtn" aria-label="{{ translate('Remove_image') }}" data-k-tip="{{ translate('Remove_image') }}"><x-k.icon name="close" :size="15" /></button>
                    <x-media-guide for="picture_to_describe" />
                    <ul class="k-writer__counsel">
                        <li>{{ translate('try_to_use_a_clean_&_avoid_blur_image') }}</li>
                        <li>{{ translate('use_as_close_as_your_product_image') }}</li>
                    </ul>
                    <div class="analyzeImageBtn_wrapper">
                        <button type="button" class="k-btn k-btn--primary k-btn--block" id="analyzeImageBtn" data-url="{{ route('admin.product.analyze-image-auto-fill') }}" data-lang="en">
                            <span class="ai-btn-animation k-writer__runs d-none" aria-hidden="true"></span><span class="btn-text">{{ translate('Generate_Product') }}</span>
                        </button>
                    </div>
                </div>

                <div id="giveTitleContent" class="ai-modal-content" style="display: none;">
                    <div class="giveTitleContent_text">
                        <p>{{ translate('say_what_the_product_is_in_a_few_words') }}</p>
                    </div>
                    <div class="k-writer__ask">
                        <input type="text" class="form-control" id="productKeywords" placeholder="{{ translate('Tell_me_about_your_item') }}" aria-label="{{ translate('Tell_me_about_your_item') }}" data-role="tagsinput">
                        <button type="button" class="k-round k-round--lit" id="generateTitleBtn" data-route="{{ route('admin.product.generate-title-suggestions') }}" data-lang="en" aria-label="{{ translate('Generate_Product_Name') }}">
                            <span class="ai-loader-animation k-writer__runs d-none" aria-hidden="true"></span><span class="text-generate-icon"><x-k.icon name="arrow-end" :size="18" :directional="true" /></span>
                        </button>
                    </div>
                    <div id="generatedTitles" style="display: none;">
                        <p class="show_generating_text d-none"><span class="k-writer__runs" aria-hidden="true"></span>{{ translate('Just_a_second') }}</p>
                        <h3 class="titlesList_title d-none">{{ translate('Suggest_Product_Name') }}</h3>
                        <div id="titlesList" class="k-writer__names"></div>
                    </div>
                </div>
            </div>
            <p class="k-writer__care">{{ translate('AI_may_make_mistakes._please_recheck_important_data.') }}</p>
        </div>
    </div>
</div>
@endif
