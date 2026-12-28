{{-- What search engines may do with the page. $seo is what was kept for an existing product, or nothing. --}}
@php
    $isHidden = $seo?->index == 'noindex';
@endphp
<fieldset class="k-engines">
    <legend>{{ translate('what_search_engines_may_do') }}</legend>
    <div class="k-answers">
        <label class="k-answer" data-k-tip="{{ translate('allow_search_engines_to_put_this_web_page_on_their_list_or_index_and_show_it_on_search_results.') }}">
            <input type="radio" name="meta_index" value="index" @checked(!$isHidden)><span>{{ translate('they_may_show_the_page') }}</span></label>
        <label class="k-answer" data-k-tip="{{ translate('disallow_search_engines_to_put_this_web_page_on_their_list_or_index_and_do_not_show_it_on_search_results.') }}">
            <input type="radio" name="meta_index" value="noindex" class="action-input-no-index-event" @checked($isHidden)><span>{{ translate('they_may_not_show_it') }}</span></label>
    </div>
    <details class="k-engines__more">
        <summary><span>{{ translate('further_rules') }}</span><x-k.icon name="chevron-down" :size="16" /></summary>
        <div class="k-engines__rules">
            <x-k.line kind="switch" for="meta_no_follow" :label="translate('No_Follow')" :hint="translate('instruct_search_engines_not_to_follow_links_from_this_web_page.')">
                <label class="switcher"><input type="checkbox" id="meta_no_follow" name="meta_no_follow" value="1" class="switcher_input input-no-index-sub-element" @checked($seo?->no_follow)><span class="switcher_control"></span></label>
            </x-k.line>
            <x-k.line kind="switch" for="meta_no_archive" :label="translate('No_Archive')" :hint="translate('instruct_search_engines_not_to_display_this_webpages_cached_or_saved_version.')">
                <label class="switcher"><input type="checkbox" id="meta_no_archive" name="meta_no_archive" value="1" class="switcher_input input-no-index-sub-element" @checked($seo?->no_archive)><span class="switcher_control"></span></label>
            </x-k.line>
            <x-k.line kind="switch" for="meta_no_image_index" :label="translate('No_Image_Index')" :hint="translate('prevents_images_from_being_listed_or_indexed_by_search_engines')">
                <label class="switcher"><input type="checkbox" id="meta_no_image_index" name="meta_no_image_index" value="1" class="switcher_input input-no-index-sub-element" @checked($seo?->no_image_index)><span class="switcher_control"></span></label>
            </x-k.line>
            <x-k.line kind="switch" for="meta_no_snippet" :label="translate('No_Snippet')" :hint="translate('instruct_search_engines_not_to_show_a_summary_or_snippet_of_this_webpages_content_in_search_results.')">
                <label class="switcher"><input type="checkbox" id="meta_no_snippet" name="meta_no_snippet" value="1" class="switcher_input input-no-index-sub-element" @checked($seo?->no_snippet)><span class="switcher_control"></span></label>
            </x-k.line>
            <x-k.line kind="switch" for="meta_max_snippet" :label="translate('max_Snippet')" :hint="translate('determine_the_maximum_length_of_a_snippet_or_preview_text_of_the_webpage.')">
                <div class="k-engines__most">
                    <input type="number" placeholder="-1" class="form-control" dir="ltr" name="meta_max_snippet_value" value="{{ $seo?->max_snippet_value ?? '-1' }}" aria-label="{{ translate('max_Snippet') }}">
                    <label class="switcher"><input type="checkbox" id="meta_max_snippet" name="meta_max_snippet" value="1" class="switcher_input" @checked($seo?->max_snippet)><span class="switcher_control"></span></label>
                </div>
            </x-k.line>
            <x-k.line kind="switch" for="meta_max_video_preview" :label="translate('max_Video_Preview')" :hint="translate('determine_the_maximum_duration_of_a_video_preview_that_search_engines_will_display')">
                <div class="k-engines__most">
                    <input type="number" placeholder="-1" class="form-control" dir="ltr" name="meta_max_video_preview_value" value="{{ $seo?->max_video_preview_value ?? '-1' }}" aria-label="{{ translate('max_Video_Preview') }}">
                    <label class="switcher"><input type="checkbox" id="meta_max_video_preview" name="meta_max_video_preview" value="1" class="switcher_input" @checked($seo?->max_video_preview)><span class="switcher_control"></span></label>
                </div>
            </x-k.line>
            <x-k.line kind="switch" for="meta_max_image_preview" :label="translate('max_Image_Preview')" :hint="translate('determine_the_maximum_size_or_dimensions_of_an_image_preview_that_search_engines_will_display.')">
                <div class="k-engines__most">
                    <select class="form-select" name="meta_max_image_preview_value" aria-label="{{ translate('max_Image_Preview') }}">
                        @foreach (['large', 'medium', 'small'] as $size)
                            <option value="{{ $size }}" @selected($seo?->max_image_preview_value == $size)>{{ translate($size) }}</option>
                        @endforeach
                    </select>
                    <label class="switcher"><input type="checkbox" id="meta_max_image_preview" name="meta_max_image_preview" value="1" class="switcher_input" @checked($seo?->max_image_preview)><span class="switcher_control"></span></label>
                </div>
            </x-k.line>
        </div>
    </details>
</fieldset>
