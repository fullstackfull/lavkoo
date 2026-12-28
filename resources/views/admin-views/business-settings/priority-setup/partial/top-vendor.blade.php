<details class="k-firsts top-vendor" name="what-comes-first" data-k-part="{{ translate('top_Vendor') }}" data-k-row="top_vendor_list_priority" data-k-by="order">
    <summary>
        <span class="k-wherein k-wherein--home" aria-hidden="true"><i></i><i></i><i></i><i></i><i class="is-here"></i></span>
        <b>{{ translate('top_Vendor') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="top_vendor_list_priority[custom_sorting_status]=0">{{ translate('as_the_shop_puts_them') }}</span>
            <span data-k-when="top_vendor_list_priority[custom_sorting_status]=1" data-k-mirror="top_vendor_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('top_vendor_list_refers_to_displaying_a_list_based_on_most_ordered_items_of_that_vendor_and_highly_rated').'.'}}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('top_Vendor') }}">
            <label for="top-vendor-default-sorting"><input id="top-vendor-default-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[custom_sorting_status]" value="0" data-parent-class="top-vendor" data-from="default-sorting" {{ $topVendorPriority?->custom_sorting_status == 1 ? '' : 'checked'}}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="top-vendor-custom-sorting"><input id="top-vendor-custom-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[custom_sorting_status]" value="1" data-parent-class="top-vendor" data-from="custom-sorting" {{ isset($topVendorPriority?->custom_sorting_status) && $topVendorPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="top_vendor_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_may_be_in_it') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-vendor-minimum-rating-4"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_4_stars') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[minimum_rating_point]" value="4" id="top-vendor-minimum-rating-4" {{ isset($topVendorPriority?->minimum_rating_point) ? ($topVendorPriority?->minimum_rating_point == '4' ? 'checked' : '') : ''}}><span>{{ translate('from_4_stars') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-minimum-rating-3-5"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_3_and_a_half_stars') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[minimum_rating_point]" value="3.5" id="top-vendor-minimum-rating-3-5" {{ isset($topVendorPriority?->minimum_rating_point) && $topVendorPriority?->minimum_rating_point == '3.5' ? 'checked' : ''}}><span>{{ translate('from_3_and_a_half_stars') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-minimum-rating-2"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_2_stars') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[minimum_rating_point]" id="top-vendor-minimum-rating-2" value="2" {{ isset($topVendorPriority?->minimum_rating_point) && $topVendorPriority?->minimum_rating_point == '2' ? 'checked' : ''}}><span>{{ translate('from_2_stars') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-minimum-rating-0"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('with_any_rating') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[minimum_rating_point]" id="top-vendor-minimum-rating-0" value="default" {{ isset($topVendorPriority?->minimum_rating_point) ? ($topVendorPriority?->minimum_rating_point == 'default' ? 'checked' : '') : 'checked' }}><span>{{ translate('with_any_rating') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-vendor-sort-by-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[sort_by]" value="order" id="top-vendor-sort-by-order" {{ isset($topVendorPriority?->sort_by) ? ($topVendorPriority?->sort_by == 'order' ? 'checked' : '') : 'checked'}}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[sort_by]" value="reviews_count" id="top-vendor-sort-by-reviews-count" {{ isset($topVendorPriority?->sort_by) && $topVendorPriority?->sort_by == 'reviews_count' ? 'checked' : ''}}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_no_order_of_their_own') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[sort_by]" id="top-vendor-sort-by-ratings" value="default" {{ isset($topVendorPriority?->sort_by) && in_array($topVendorPriority?->sort_by, ['default', 'rating']) ? 'checked' : ''}}><span>{{ translate('in_no_order_of_their_own') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('shops_on_holiday') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-vendor-vacation-mode-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[vacation_mode_sorting]" value="desc" data-parent-class="top-vendor" id="top-vendor-vacation-mode-last" {{ isset($topVendorPriority?->vacation_mode_sorting) && $topVendorPriority?->vacation_mode_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-vacation-mode-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[vacation_mode_sorting]" value="hide" data-parent-class="top-vendor" id="top-vendor-vacation-mode-remove" {{ isset($topVendorPriority?->vacation_mode_sorting) ? ($topVendorPriority?->vacation_mode_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-vacation-mode-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[vacation_mode_sorting]" value="default" data-parent-class="top-vendor" id="top-vendor-vacation-mode-default" {{ isset($topVendorPriority?->vacation_mode_sorting) ?( $topVendorPriority?->vacation_mode_sorting == 'default' ? 'checked' : '' ) : 'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('shops_that_are_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-vendor-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[temporary_close_sorting]" value="desc" data-parent-class="top-vendor" id="top-vendor-temporary-close-last" {{ isset($topVendorPriority?->temporary_close_sorting) && $topVendorPriority?->temporary_close_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[temporary_close_sorting]" value="hide" data-parent-class="top-vendor" id="top-vendor-temporary-close-remove" {{ isset($topVendorPriority?->temporary_close_sorting) ? ($topVendorPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-vendor-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('top_Vendor') }}" name="top_vendor_list_priority[temporary_close_sorting]" value="default" data-parent-class="top-vendor" id="top-vendor-temporary-close-default" {{ isset($topVendorPriority?->temporary_close_sorting) ?( $topVendorPriority?->temporary_close_sorting == 'default' ? 'checked' : '' ) : 'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
