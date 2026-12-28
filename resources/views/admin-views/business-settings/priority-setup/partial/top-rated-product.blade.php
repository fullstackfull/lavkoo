<details class="k-firsts top-rated-product" name="what-comes-first" data-k-part="{{ translate('top_Rated_Products') }}" data-k-row="top_rated_product_list_priority" data-k-by="reviews_count">
    <summary>
        <span class="k-wherein k-wherein--home" aria-hidden="true"><i></i><i></i><i class="is-here"></i><i></i><i></i></span>
        <b>{{ translate('top_Rated_Products') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="top_rated_product_list_priority[custom_sorting_status]=0">{{ translate('most_reviewed_first') }}</span>
            <span data-k-when="top_rated_product_list_priority[custom_sorting_status]=1" data-k-mirror="top_rated_product_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('top_rated_products_are_the_mostly_ordered_product_list_of_customer_choice_which_are_highly_rated_and_reviewed') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('top_Rated_Products') }}">
            <label for="top-rated-product-default-sorting"><input id="top-rated-product-default-sorting" class="visually-hidden switcher-input-js" type="radio" name="top_rated_product_list_priority[custom_sorting_status]" value="0" data-parent-class="top-rated-product" data-from="default-sorting" {{ $topRatedProductListPriority?->custom_sorting_status == 1 ? '' : 'checked'}}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="top-rated-product-custom-sorting"><input id="top-rated-product-custom-sorting" class="visually-hidden switcher-input-js" type="radio" name="top_rated_product_list_priority[custom_sorting_status]" value="1" data-parent-class="top-rated-product" data-from="custom-sorting" {{ isset($topRatedProductListPriority?->custom_sorting_status) && $topRatedProductListPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="top_rated_product_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_may_be_in_it') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-rated-product-minimum-rating-4"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_4_stars') }}" name="top_rated_product_list_priority[minimum_rating_point]" value="4" id="top-rated-product-minimum-rating-4" {{ isset($topRatedProductListPriority?->minimum_rating_point) ? ($topRatedProductListPriority?->minimum_rating_point == '4' ? 'checked' : '') : ''}}><span>{{ translate('from_4_stars') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-minimum-rating-3-5"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_3_and_a_half_stars') }}" name="top_rated_product_list_priority[minimum_rating_point]" value="3.5" id="top-rated-product-minimum-rating-3-5" {{ isset($topRatedProductListPriority?->minimum_rating_point) && $topRatedProductListPriority?->minimum_rating_point == '3.5' ? 'checked' : ''}}><span>{{ translate('from_3_and_a_half_stars') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-minimum-rating-2"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_2_stars') }}" name="top_rated_product_list_priority[minimum_rating_point]" id="top-rated-product-minimum-rating-2" value="2" {{ isset($topRatedProductListPriority?->minimum_rating_point) && $topRatedProductListPriority?->minimum_rating_point == '3' ? 'checked' : ''}}><span>{{ translate('from_2_stars') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-minimum-rating-0"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('with_any_rating') }}" name="top_rated_product_list_priority[minimum_rating_point]" id="top-rated-product-minimum-rating-0" value="default" {{ isset($topRatedProductListPriority?->minimum_rating_point) ? ($topRatedProductListPriority?->minimum_rating_point == 'default' ? 'checked' : '') : 'checked' }}><span>{{ translate('with_any_rating') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-rated-product-sort-by-most-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" name="top_rated_product_list_priority[sort_by]" value="most_order" id="top-rated-product-sort-by-most-order" {{ isset($topRatedProductListPriority?->sort_by) ? ($topRatedProductListPriority?->sort_by == 'most_order' ? 'checked' : '') : 'checked'}}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" name="top_rated_product_list_priority[sort_by]" value="reviews_count" id="top-rated-product-sort-by-reviews-count" {{ isset($topRatedProductListPriority?->sort_by) && $topRatedProductListPriority?->sort_by == 'reviews_count' ? 'checked' : ''}}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('best_rated_first') }}" name="top_rated_product_list_priority[sort_by]" value="rating" id="top-rated-product-sort-by-ratings" {{ isset($topRatedProductListPriority?->sort_by) && $topRatedProductListPriority?->sort_by == 'rating' ? 'checked' : ''}}><span>{{ translate('best_rated_first') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_that_are_sold_out') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-rated-product-stock-out-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" name="top_rated_product_list_priority[out_of_stock_product]" value="desc" data-parent-class="top-rated-product" id="top-rated-product-stock-out-remove" {{ isset($topRatedProductListPriority?->out_of_stock_product) && $topRatedProductListPriority?->out_of_stock_product == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-stock-out-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" name="top_rated_product_list_priority[out_of_stock_product]" value="hide" data-parent-class="top-rated-product" id="top-rated-product-stock-out-last" {{ isset($topRatedProductListPriority?->out_of_stock_product) && $topRatedProductListPriority?->out_of_stock_product == 'hide' ? 'checked' : ''}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-stock-out-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" name="top_rated_product_list_priority[out_of_stock_product]" value="default" data-parent-class="top-rated-product" id="top-rated-product-stock-out-default" {{ isset($topRatedProductListPriority?->out_of_stock_product) ? ($topRatedProductListPriority?->out_of_stock_product == 'default' ? 'checked' : '') :'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_of_a_shop_that_is_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="top-rated-product-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" name="top_rated_product_list_priority[temporary_close_sorting]" value="desc" data-parent-class="top-rated-product" id="top-rated-product-temporary-close-last" {{ isset($topRatedProductListPriority?->temporary_close_sorting) && $topRatedProductListPriority?->temporary_close_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" name="top_rated_product_list_priority[temporary_close_sorting]" value="hide" data-parent-class="top-rated-product" id="top-rated-product-temporary-close-remove" {{ isset($topRatedProductListPriority?->temporary_close_sorting) ? ($topRatedProductListPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="top-rated-product-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" name="top_rated_product_list_priority[temporary_close_sorting]" value="default" data-parent-class="top-rated-product" id="top-rated-product-temporary-close-default" {{ isset($topRatedProductListPriority?->temporary_close_sorting) ?($topRatedProductListPriority?->temporary_close_sorting == 'default' ? 'checked' : '' ) : 'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
