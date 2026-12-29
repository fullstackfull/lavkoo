{{-- The writing help from nothing: a picture or a few words, and the sheet is filled from them. Every step of it is a page of this window; its script turns them. --}}
<div class="modal fade k-dialog k-helper" id="aiAssistantModalBlog" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="modalTitleBlog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            <header class="k-dialog__head">
                <h2 id="modalTitleBlog">{{ translate('AI_Assistant') }}</h2>
                <p>{{ translate('it_fills_the_sheet_and_you_read_it_before_you_publish') }}</p>
            </header>
            <div class="modal-body">
                <div id="mainAiContentBlog" class="ai-modal-content-blog k-helper__ways">
                    <button type="button" class="ai-action-btn-blog" data-action="upload"><x-k.icon name="image" :size="24" /><b>{{ translate('Upload_Image') }}</b><span>{{ translate('the_whole_article_from_a_picture_and_a_few_words') }}</span></button>
                    <button type="button" class="ai-action-btn-blog" data-action="title"><x-k.icon name="text" :size="24" /><b>{{ translate('Generate_Blog_Title') }}</b><span>{{ translate('it_suggests_titles_from_a_few_words') }}</span></button>
                </div>

                <div id="uploadImageContentBlog" class="ai-modal-content-blog">
                    <label class="k-helper__photo upload-zone" id="chooseImageBtnBlog">
                        <input type="file" data-picture="blog_picture_to_describe" id="aiImageUploadBlog" class="image-compressor visually-hidden" accept="image/*">
                        <input type="file" data-picture="blog_picture_to_describe" id="aiImageUploadOriginalBlog" class="d-none" accept="{{ getFileUploadFormats(skip: '.svg')  }}">
                        <input type="hidden" id="fileUploadFormat" value="{{ getFileUploadFormats(skip: '.svg') }}">
                        <span class="text-box"><x-k.icon name="image" :size="26" /><b>{{ translate('choose_a_picture') }}</b><span>{{ translate('or_drop_it_here') }}</span></span>
                        <span id="imagePreviewBlog"><img id="previewImgBlog" src="" alt="{{ translate('Preview') }}"></span>
                    </label>
                    <button type="button" class="k-round k-round--small remove_image_btn k-helper__drop" id="removeImageBtn" aria-label="{{ translate('Remove_image') }}" data-k-tip="{{ translate('Remove_image') }}"><x-k.icon name="close" :size="15" /></button>
                    <x-media-guide for="blog_picture_to_describe" />
                    <x-k.field :label="translate('Description')" for="blog_description">
                        <textarea name="description" id="blog_description" class="form-control" rows="3" dir="auto" placeholder="{{ translate('Describe_about_blog') }}"></textarea>
                    </x-k.field>
                    <button type="button" class="btn btn-primary" id="analyzeBlogImageBtn" data-url="{{ route('admin.blog.analyze-image-auto-fill') }}" data-lang="en">
                        <span class="ai-btn-animation k-helper__runs d-none" aria-hidden="true"></span><span class="btn-text">{{ translate('Generate_Blog') }}</span>
                    </button>
                </div>

                <div id="giveTitleContentBlog" class="ai-modal-content-blog">
                    <div class="giveTitleContent_text">
                        <p>{{ translate('say_what_the_article_is_about_as_you_would_say_it_to_a_friend') }}</p>
                        <ul>
                            <li>{{ translate('i_want_to_write_a_blog_about_the_top_fashion_trends_this_season') }}</li>
                            <li>{{ translate('i_want_to_create_content_that_promotes_our_new_skincare_line') }}</li>
                        </ul>
                    </div>
                    <div class="k-helper__ask">
                        <input type="text" class="form-control" name="blogKeywords" id="blogKeywords" placeholder="{{ translate('tell_me_about_your_blog') }}" aria-label="{{ translate('tell_me_about_your_blog') }}" data-role="tagsinput">
                        <button type="button" class="k-round k-round--lit" id="generateBlogTitleBtn" data-route="{{ route('admin.blog.generate-title-suggestions') }}" data-lang="en" aria-label="{{ translate('Generate_Title') }}">
                            <span class="ai-btn-animation k-helper__runs d-none" aria-hidden="true"></span><span class="text-generate-icon"><x-k.icon name="arrow-end" :size="18" :directional="true" /></span>
                        </button>
                    </div>
                    <div id="generatedTitles">
                        <p class="show_generating_text d-none"><span class="k-helper__runs" aria-hidden="true"></span>{{ translate('Just_a_second') }}</p>
                        <h3 class="titlesList_title d-none">{{ translate('Suggest_Blog_Title') }}</h3>
                        <div id="titlesList" class="k-helper__titles"></div>
                    </div>
                </div>
                <button type="button" class="k-btn k-btn--quiet ai_backBtn"><x-k.icon name="chevron-start" :size="16" :directional="true" /><span>{{ translate('Back') }}</span></button>
            </div>
            <p class="k-helper__care">{{ translate('AI_may_make_mistakes._please_recheck_important_data.') }}</p>
        </div>
    </div>
</div>
