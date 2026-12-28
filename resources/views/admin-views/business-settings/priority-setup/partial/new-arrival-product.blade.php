<details class="k-firsts new-arrival-product" name="what-comes-first" data-k-part="{{ translate('new_Arrival_Products') }}" data-k-row="new_arrival_product_list_priority" data-k-by="latest_created">
    <summary>
        <span class="k-wherein k-wherein--home" aria-hidden="true"><i></i><i class="is-here"></i><i></i><i></i><i></i></span>
        <b>{{ translate('new_Arrival_Products') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="new_arrival_product_list_priority[custom_sorting_status]=0">{{ translate('newest_first') }}</span>
            <span data-k-when="new_arrival_product_list_priority[custom_sorting_status]=1" data-k-mirror="new_arrival_product_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('these_new_arrival_products_are_items_recently_added_to_the_list_within_a_specific_time_frame_and_have_positive_reviews_&_ratings') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('new_Arrival_Products') }}">
            <label for="new-arrival-product-default-sorting"><input id="new-arrival-product-default-sorting" class="visually-hidden switcher-input-js" name="new_arrival_product_list_priority[custom_sorting_status]" value="0" type="radio" data-k-name="{{ translate('new_Arrival_Products') }}" data-parent-class="new-arrival-product" data-from="default-sorting" {{ $newArrivalProductListPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="new-arrival-product-custom-sorting"><input id="new-arrival-product-custom-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[custom_sorting_status]" value="1" data-parent-class="new-arrival-product" data-from="custom-sorting" {{ isset($newArrivalProductListPriority?->custom_sorting_status) && $newArrivalProductListPriority?->custom_sorting_status == 1 ? 'checked' : '' }}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="new_arrival_product_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <div class="k-firsts__ask form-group">
                <label for="new-arrival-duration">{{ translate('a_product_is_new_for') }}</label>
                <span class="k-firsts__time">
                    <input type="number" class="form-control" id="new-arrival-duration" name="new_arrival_product_list_priority[duration]" min="1" placeholder="{{ translate('ex') . ': 5' }}" value="{{ isset($newArrivalProductListPriority?->duration) ? $newArrivalProductListPriority?->duration : 1 }}" required>
                    <select class="form-select" name="new_arrival_product_list_priority[duration_type]" aria-label="{{ translate('set_duration') }}">
                        <option value="days" {{ isset($newArrivalProductListPriority?->duration_type) && $newArrivalProductListPriority?->duration_type == 'days' ? 'selected' : '' }}>{{ translate('Days') }}</option>
                        <option value="month" {{ isset($newArrivalProductListPriority?->duration_type) && $newArrivalProductListPriority?->duration_type == 'month' ? 'selected' : '' }}>{{ translate('Month') }}</option>
                    </select>
                </span>
            </div>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="new-arrival-product-sort-by-latest-created"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('newest_first') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[sort_by]" value="latest_created" id="new-arrival-product-sort-by-latest-created" {{ isset($newArrivalProductListPriority?->sort_by) && $newArrivalProductListPriority?->sort_by == 'latest_created' ? 'checked' : '' }}><span>{{ translate('newest_first') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[sort_by]" value="reviews_count" id="new-arrival-product-sort-by-reviews-count" {{ isset($newArrivalProductListPriority?->sort_by) && $newArrivalProductListPriority?->sort_by == 'reviews_count' ? 'checked' : '' }}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('best_rated_first') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[sort_by]" value="rating" id="new-arrival-product-sort-by-ratings" {{ isset($newArrivalProductListPriority?->sort_by) && $newArrivalProductListPriority?->sort_by == 'rating' ? 'checked' : '' }}><span>{{ translate('best_rated_first') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-alphabetic-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_a_to_z') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[sort_by]" value="a_to_z" id="new-arrival-product-alphabetic-order" {{ isset($newArrivalProductListPriority?->sort_by) && $newArrivalProductListPriority?->sort_by == 'a_to_z' ? 'checked' : '' }}><span>{{ translate('from_a_to_z') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-alphabetic-order-reverse"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_z_to_a') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[sort_by]" value="z_to_a" id="new-arrival-product-alphabetic-order-reverse" {{ isset($newArrivalProductListPriority?->sort_by) && $newArrivalProductListPriority?->sort_by == 'z_to_a' ? 'checked' : '' }}><span>{{ translate('from_z_to_a') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_that_are_sold_out') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="new-arrival-product-stock-out-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[out_of_stock_product]" value="desc" data-parent-class="new-arrival-product" id="new-arrival-product-stock-out-remove" {{ isset($newArrivalProductListPriority?->out_of_stock_product) && $newArrivalProductListPriority?->out_of_stock_product == 'desc' ? 'checked' : '' }}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-stock-out-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[out_of_stock_product]" value="hide" data-parent-class="new-arrival-product" id="new-arrival-product-stock-out-last" {{ isset($newArrivalProductListPriority?->out_of_stock_product) && $newArrivalProductListPriority?->out_of_stock_product == 'hide' ? 'checked' : '' }}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-stock-out-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[out_of_stock_product]" value="default" data-parent-class="new-arrival-product" id="new-arrival-product-stock-out-default" {{ isset($newArrivalProductListPriority?->out_of_stock_product) ? ($newArrivalProductListPriority?->out_of_stock_product == 'default' ? 'checked' : '') : 'checked' }}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_of_a_shop_that_is_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="new-arrival-product-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[temporary_close_sorting]" value="desc" data-parent-class="new-arrival-product" id="new-arrival-product-temporary-close-last" {{ isset($newArrivalProductListPriority?->temporary_close_sorting) && $newArrivalProductListPriority?->temporary_close_sorting == 'desc' ? 'checked' : '' }}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[temporary_close_sorting]" value="hide" data-parent-class="new-arrival-product" id="new-arrival-product-temporary-close-remove" {{ isset($newArrivalProductListPriority?->temporary_close_sorting) ? ($newArrivalProductListPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') : 'checked' }}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="new-arrival-product-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('new_Arrival_Products') }}" name="new_arrival_product_list_priority[temporary_close_sorting]" value="default" data-parent-class="new-arrival-product" id="new-arrival-product-temporary-close-default" {{ isset($newArrivalProductListPriority?->temporary_close_sorting) ? ($newArrivalProductListPriority?->temporary_close_sorting == 'default' ? 'checked' : '') : 'checked' }}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
