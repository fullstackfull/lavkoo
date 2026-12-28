{{-- The second sheet: the article as a stranger meets it, in a list of search results and in a message of a friend. $seo is what was kept, $share the picture that is shown now. --}}
<section class="k-manu__found seo_wrapper" aria-labelledby="how-it-is-found">
    <div class="outline-wrapper">
        <div class="bg-animate">
            <header class="k-manu__found-head">
                <h2 id="how-it-is-found">{{ translate('how_it_is_found_and_shared') }}</h2>
                <x-k.writes class="blog_seo_section_auto_fill" id="seo_section_auto_fill" :asks="route('admin.blog.seo-section-auto-fill')" />
            </header>
            <div class="k-manu__meets">
                <div class="k-manu__searched">
                    <figure class="k-found" aria-label="{{ translate('as_a_search_engine_shows_it') }}">
                        <span class="k-found__where" dir="ltr">{{ parse_url(url('/'), PHP_URL_HOST) }} › blog</span>
                        <b dir="auto" data-k-found="title"></b>
                        <p dir="auto" data-k-found="text" data-k-none="{{ translate('the_first_lines_of_the_article_stand_here') }}"></p>
                    </figure>
                    <x-k.field :label="translate('meta_Title')" for="meta_title" :help="translate('without_it_the_title_of_the_article_is_shown')">
                        <input type="text" name="meta_title" placeholder="{{ translate('meta_Title') }}" class="form-control" id="meta_title" value="{{ $seo?->title }}" dir="auto">
                    </x-k.field>
                    <x-k.field :label="translate('meta_Description')" for="meta_description">
                        <x-slot:beside><x-k.room most="160" /></x-slot:beside>
                        <textarea rows="3" name="meta_description" id="meta_description" class="form-control" data-maxlength="160" dir="auto"
                                  placeholder="{{ translate('write_a_short_description_of_the_blog') }}">{{ $seo?->description }}</textarea>
                    </x-k.field>
                    @include('admin-views.product.partials._seo-section', ['seo' => $seo])
                </div>
                <div class="k-manu__shared">
                    <div class="k-sharecard">
                        <x-k.drop shape="1200/630" :src="$share" for="meta_image_input" :alt="translate('Meta_Image')">
                            <input type="file" data-picture="social_sharing" name="meta_image" id="meta_image_input" class="upload-file__input single_file_input" accept="{{getFileUploadFormats(skip: '.svg')}}" value="" aria-label="{{ translate('Meta_Image') }}">
                        </x-k.drop>
                        <p aria-hidden="true"><span dir="ltr">{{ parse_url(url('/'), PHP_URL_HOST) }}</span><b dir="auto" data-k-found="title"></b></p>
                    </div>
                    <x-media-guide for="social_sharing" />
                </div>
            </div>
        </div>
    </div>
</section>
