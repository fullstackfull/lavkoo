<details class="k-firsts category-wise-product" name="what-comes-first" data-k-part="{{ translate('Category_Wise_Product_List') }}" data-k-row="category_wise_product_list_priority" data-k-by="most_order">
    <summary>
        <span class="k-wherein k-wherein--list" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
        <b>{{ translate('Category_Wise_Product_List') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="category_wise_product_list_priority[custom_sorting_status]=0">{{ translate('most_ordered_first') }}</span>
            <span data-k-when="category_wise_product_list_priority[custom_sorting_status]=1" data-k-mirror="category_wise_product_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('category_or_subcategory_wise_product_list_is_for_displaying_the_products_which_are_mostly_ordered').', '.translate('_have_positive_reviews_&_ratings_and_in_alphabetical_order') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('Category_Wise_Product_List') }}">
            <label for="category-wise-product-default-sorting"><input id="category-wise-product-default-sorting" class="visually-hidden switcher-input-js" type="radio" name="category_wise_product_list_priority[custom_sorting_status]" value="0" data-parent-class="category-wise-product" data-from="default-sorting" {{ $categoryWiseProductListPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="category-wise-product-custom-sorting"><input id="category-wise-product-custom-sorting" class="visually-hidden switcher-input-js" type="radio" name="category_wise_product_list_priority[custom_sorting_status]" value="1" data-parent-class="category-wise-product" data-from="custom-sorting" {{ isset($categoryWiseProductListPriority?->custom_sorting_status) && $categoryWiseProductListPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="category_wise_product_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="category-wise-product-sort-by-most-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" name="category_wise_product_list_priority[sort_by]" value="most_order" id="category-wise-product-sort-by-most-order" {{ isset($categoryWiseProductListPriority?->sort_by) ? ($categoryWiseProductListPriority?->sort_by == 'most_order' ? 'checked' : '') : 'checked'}}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" name="category_wise_product_list_priority[sort_by]" value="reviews_count" id="category-wise-product-sort-by-reviews-count" {{ isset($categoryWiseProductListPriority?->sort_by) && $categoryWiseProductListPriority?->sort_by == 'reviews_count' ? 'checked' : ''}}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('best_rated_first') }}" name="category_wise_product_list_priority[sort_by]" value="rating" id="category-wise-product-sort-by-ratings" {{ isset($categoryWiseProductListPriority?->sort_by) && $categoryWiseProductListPriority?->sort_by == 'rating' ? 'checked' : ''}}><span>{{ translate('best_rated_first') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-alphabetic-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_a_to_z') }}" name="category_wise_product_list_priority[sort_by]" value="a_to_z" id="category-wise-product-alphabetic-order" {{ isset($categoryWiseProductListPriority?->sort_by) && $categoryWiseProductListPriority?->sort_by == 'a_to_z' ? 'checked' : ''}}><span>{{ translate('from_a_to_z') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-alphabetic-order-reverse"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_z_to_a') }}" name="category_wise_product_list_priority[sort_by]" value="z_to_a" id="category-wise-product-alphabetic-order-reverse" {{ isset($categoryWiseProductListPriority?->sort_by) && $categoryWiseProductListPriority?->sort_by == 'z_to_a' ? 'checked' : ''}}><span>{{ translate('from_z_to_a') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_that_are_sold_out') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="category-wise-product-stock-out-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" name="category_wise_product_list_priority[out_of_stock_product]" value="desc" data-parent-class="category-wise-product" id="category-wise-product-stock-out-remove" {{ isset($categoryWiseProductListPriority?->out_of_stock_product) && $categoryWiseProductListPriority?->out_of_stock_product == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-stock-out-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" name="category_wise_product_list_priority[out_of_stock_product]" value="hide" data-parent-class="category-wise-product" id="category-wise-product-stock-out-last" {{ isset($categoryWiseProductListPriority?->out_of_stock_product) && $categoryWiseProductListPriority?->out_of_stock_product == 'hide' ? 'checked' : ''}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-stock-out-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" name="category_wise_product_list_priority[out_of_stock_product]" value="default" data-parent-class="category-wise-product" id="category-wise-product-stock-out-default" {{ isset($categoryWiseProductListPriority?->out_of_stock_product) ? ($categoryWiseProductListPriority?->out_of_stock_product == 'default' ? 'checked' : '') :'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_of_a_shop_that_is_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="category-wise-product-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" name="category_wise_product_list_priority[temporary_close_sorting]" value="desc" data-parent-class="category-wise-product" id="category-wise-product-temporary-close-last" {{ isset($categoryWiseProductListPriority?->temporary_close_sorting) && $categoryWiseProductListPriority?->temporary_close_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" name="category_wise_product_list_priority[temporary_close_sorting]" value="hide" data-parent-class="category-wise-product" id="category-wise-product-temporary-close-remove" {{ isset($categoryWiseProductListPriority?->temporary_close_sorting) ? ($categoryWiseProductListPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="category-wise-product-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" name="category_wise_product_list_priority[temporary_close_sorting]" value="default" data-parent-class="category-wise-product" id="category-wise-product-temporary-close-default" {{ isset($categoryWiseProductListPriority?->temporary_close_sorting) ?($categoryWiseProductListPriority?->temporary_close_sorting == 'default' ? 'checked' : '' ) : 'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
