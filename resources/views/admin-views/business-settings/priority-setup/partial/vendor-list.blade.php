<details class="k-firsts vendor-list" name="what-comes-first" data-k-part="{{ translate('vendor_List') }}" data-k-row="vendor_list_priority" data-k-by="first_created">
    <summary>
        <span class="k-wherein k-wherein--list" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
        <b>{{ translate('vendor_List') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="vendor_list_priority[custom_sorting_status]=0">{{ translate('oldest_first') }}</span>
            <span data-k-when="vendor_list_priority[custom_sorting_status]=1" data-k-mirror="vendor_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('the_Vendor_list_arranges_all_vendors_based_on_the_latest_join_that_are_highly_rated_by_customer_choice_and_also_in_alphabetic_order') }} .</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('vendor_List') }}">
            <label for="vendor-list-default-sorting"><input id="vendor-list-default-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[custom_sorting_status]" value="0" data-parent-class="vendor-list" data-from="default-sorting" {{ $vendorListPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="vendor-list-custom-sorting"><input id="vendor-list-custom-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[custom_sorting_status]" value="1" data-parent-class="vendor-list" data-from="custom-sorting" {{ isset($vendorListPriority?->custom_sorting_status) && $vendorListPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="vendor_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="vendor-list-sort-by-latest-created"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('newest_first') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[sort_by]" value="latest_created" id="vendor-list-sort-by-latest-created" {{ isset($vendorListPriority?->sort_by) && $vendorListPriority?->sort_by == 'latest_created' ? 'checked' : ''}}><span>{{ translate('newest_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-sort-by-first-created"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('oldest_first') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[sort_by]" value="first_created" id="vendor-list-sort-by-first-created" {{ isset($vendorListPriority?->sort_by) && $vendorListPriority?->sort_by == 'first_created' ? 'checked' : ''}}><span>{{ translate('oldest_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-sort-by-most-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[sort_by]" value="most_order" id="vendor-list-sort-by-most-order" {{ isset($vendorListPriority?->sort_by) ? ($vendorListPriority?->sort_by == 'most_order' ? 'checked' : '') : 'checked'}}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[sort_by]" id="vendor-list-sort-by-reviews-count" value="reviews_count" {{ isset($vendorListPriority?->sort_by) && $vendorListPriority?->sort_by == 'reviews_count' ? 'checked' : ''}}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('best_rated_first') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[sort_by]" id="vendor-list-sort-by-ratings" value="rating" {{ isset($vendorListPriority?->sort_by) && $vendorListPriority?->sort_by == 'rating' ? 'checked' : ''}}><span>{{ translate('best_rated_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-alphabetic-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_a_to_z') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[sort_by]" value="a_to_z" id="vendor-list-alphabetic-order" {{ isset($vendorListPriority?->sort_by) && $vendorListPriority?->sort_by == 'a_to_z' ? 'checked' : ''}}><span>{{ translate('from_a_to_z') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-alphabetic-order-reverse"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_z_to_a') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[sort_by]" value="z_to_a" id="vendor-list-alphabetic-order-reverse" {{ isset($vendorListPriority?->sort_by) && $vendorListPriority?->sort_by == 'z_to_a' ? 'checked' : ''}}><span>{{ translate('from_z_to_a') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('shops_on_holiday') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="vendor-list-vacation-mode-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[vacation_mode_sorting]" value="desc" data-parent-class="vendor-list" id="vendor-list-vacation-mode-last" {{ isset($vendorListPriority?->vacation_mode_sorting) && $vendorListPriority?->vacation_mode_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-vacation-mode-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[vacation_mode_sorting]" value="hide" data-parent-class="vendor-list" id="vendor-list-vacation-mode-remove" {{ isset($vendorListPriority?->vacation_mode_sorting) ? ($vendorListPriority?->vacation_mode_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-vacation-mode-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[vacation_mode_sorting]" value="default" data-parent-class="vendor-list" id="vendor-list-vacation-mode-default" {{ isset($vendorListPriority?->vacation_mode_sorting) ? ($vendorListPriority?->vacation_mode_sorting == 'default' ? 'checked' : '') :'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('shops_that_are_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="vendor-list-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[temporary_close_sorting]" value="desc" data-parent-class="vendor-list" id="vendor-list-temporary-close-last" {{ isset($vendorListPriority?->temporary_close_sorting) && $vendorListPriority?->temporary_close_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[temporary_close_sorting]" value="hide" data-parent-class="vendor-list" id="vendor-list-temporary-close-remove" {{ isset($vendorListPriority?->temporary_close_sorting) ? ($vendorListPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('vendor_List') }}" name="vendor_list_priority[temporary_close_sorting]" value="default" data-parent-class="vendor-list" id="vendor-list-temporary-close-default" {{ isset($vendorListPriority?->temporary_close_sorting) ?( $vendorListPriority?->temporary_close_sorting == 'default' ? 'checked' : '' ) : 'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
