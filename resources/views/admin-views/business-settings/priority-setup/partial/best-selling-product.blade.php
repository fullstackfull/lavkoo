<details class="k-firsts best-selling-product" name="what-comes-first" data-k-part="{{ translate('best_Selling_Products') }}" data-k-row="best_selling_product_list_priority" data-k-by="most_order">
    <summary>
        <span class="k-wherein k-wherein--home" aria-hidden="true"><i></i><i></i><i></i><i class="is-here"></i><i></i></span>
        <b>{{ translate('best_Selling_Products') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="best_selling_product_list_priority[custom_sorting_status]=0">{{ translate('most_ordered_first') }}</span>
            <span data-k-when="best_selling_product_list_priority[custom_sorting_status]=1" data-k-mirror="best_selling_product_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('best_selling_products_are_those_items_that_are_purchased_by_customers_mostly_compared_to_other_products_within_a_specific_period') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('best_Selling_Products') }}">
            <label for="best-selling-product-default-sorting"><input id="best-selling-product-default-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('best_Selling_Products') }}" data-parent-class="best-selling-product" data-from="default-sorting" name="best_selling_product_list_priority[custom_sorting_status]" value="0" {{ $bestSellingProductListPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="best-selling-product-custom-sorting"><input id="best-selling-product-custom-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[custom_sorting_status]" value="1" data-parent-class="best-selling-product" data-from="custom-sorting" {{ isset($bestSellingProductListPriority?->custom_sorting_status) && $bestSellingProductListPriority?->custom_sorting_status == 1 ? 'checked' : '' }}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="best_selling_product_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="best-selling-product-sort-by-most-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[sort_by]" value="most_order" id="best-selling-product-sort-by-most-order" {{ isset($bestSellingProductListPriority?->sort_by) ? ($bestSellingProductListPriority?->sort_by == 'most_order' ? 'checked' : '') : 'checked' }}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="best-selling-product-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[sort_by]" value="reviews_count" id="best-selling-product-sort-by-reviews-count" {{ isset($bestSellingProductListPriority?->sort_by) && $bestSellingProductListPriority?->sort_by == 'reviews_count' ? 'checked' : '' }}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="best-selling-product-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('best_rated_first') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[sort_by]" value="rating" id="best-selling-product-sort-by-ratings" {{ isset($bestSellingProductListPriority?->sort_by) && $bestSellingProductListPriority?->sort_by == 'rating' ? 'checked' : '' }}><span>{{ translate('best_rated_first') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_that_are_sold_out') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="best-selling-product-stock-out-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[out_of_stock_product]" value="desc" data-parent-class="best-selling-product" id="best-selling-product-stock-out-remove" {{ isset($bestSellingProductListPriority?->out_of_stock_product) && $bestSellingProductListPriority?->out_of_stock_product == 'desc' ? 'checked' : '' }}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="best-selling-product-stock-out-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[out_of_stock_product]" value="hide" data-parent-class="best-selling-product" id="best-selling-product-stock-out-last" {{ isset($bestSellingProductListPriority?->out_of_stock_product) && $bestSellingProductListPriority?->out_of_stock_product == 'hide' ? 'checked' : '' }}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="best-selling-product-stock-out-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[out_of_stock_product]" value="default" data-parent-class="best-selling-product" id="best-selling-product-stock-out-default" {{ isset($bestSellingProductListPriority?->out_of_stock_product) ? ($bestSellingProductListPriority?->out_of_stock_product == 'default' ? 'checked' : '') :'checked' }}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_of_a_shop_that_is_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="best-selling-product-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[temporary_close_sorting]" value="desc" data-parent-class="best-selling-product" id="best-selling-product-temporary-close-last" {{ isset($bestSellingProductListPriority?->temporary_close_sorting) && $bestSellingProductListPriority?->temporary_close_sorting == 'desc' ? 'checked' : '' }}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="best-selling-product-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[temporary_close_sorting]" value="hide" data-parent-class="best-selling-product" id="best-selling-product-temporary-close-remove" {{ isset($bestSellingProductListPriority?->temporary_close_sorting) ? ($bestSellingProductListPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') :'checked' }}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="best-selling-product-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('best_Selling_Products') }}" name="best_selling_product_list_priority[temporary_close_sorting]" value="default" data-parent-class="best-selling-product" id="best-selling-product-temporary-close-default" {{ isset($bestSellingProductListPriority?->temporary_close_sorting) ?($bestSellingProductListPriority?->temporary_close_sorting == 'default' ? 'checked' : '' ) : 'checked' }}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
