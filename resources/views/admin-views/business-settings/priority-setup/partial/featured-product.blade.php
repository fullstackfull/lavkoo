<details class="k-firsts featured-product" name="what-comes-first" data-k-part="{{ translate('featured_Products') }}" data-k-row="featured_product_priority" data-k-by="latest_created">
    <summary>
        <span class="k-wherein k-wherein--home" aria-hidden="true"><i class="is-here"></i><i></i><i></i><i></i><i></i></span>
        <b>{{ translate('featured_Products') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="featured_product_priority[custom_sorting_status]=0">{{ translate('newest_first') }}</span>
            <span data-k-when="featured_product_priority[custom_sorting_status]=1" data-k-mirror="featured_product_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('the_featured_product_means_the_product_list_which_are_mostly_ordered').' , '.translate('_customers_choice_and_have_good_reviews_and_ratings') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('featured_Products') }}">
            <label for="featured-product-default-sorting"><input id="featured-product-default-sorting" class="visually-hidden switcher-input-js" type="radio" name="featured_product_priority[custom_sorting_status]" value="0" data-parent-class="featured-product" data-from="default-sorting" {{ $featureProductPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="featured-product-custom-sorting"><input id="featured-product-custom-sorting" class="visually-hidden switcher-input-js" type="radio" name="featured_product_priority[custom_sorting_status]" value="1" data-parent-class="featured-product" data-from="custom-sorting" {{ isset($featureProductPriority?->custom_sorting_status) && $featureProductPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="featured_product_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="featured-product-sort-by-latest-created"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('newest_first') }}" name="featured_product_priority[sort_by]" value="latest_created" id="featured-product-sort-by-latest-created" {{ isset($featureProductPriority?->sort_by) && $featureProductPriority?->sort_by == 'latest_created' ? 'checked' : ''}}><span>{{ translate('newest_first') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-sort-by-first-created"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('oldest_first') }}" name="featured_product_priority[sort_by]" value="first_created" id="featured-product-sort-by-first-created" {{ isset($featureProductPriority?->sort_by) && $featureProductPriority?->sort_by == 'first_created' ? 'checked' : ''}}><span>{{ translate('oldest_first') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-sort-by-most-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" name="featured_product_priority[sort_by]" value="most_order" id="featured-product-sort-by-most-order" {{ isset($featureProductPriority?->sort_by) ? ($featureProductPriority?->sort_by == 'most_order' ? 'checked' : '') : 'checked'}}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" name="featured_product_priority[sort_by]" value="reviews_count" id="featured-product-sort-by-reviews-count" {{ isset($featureProductPriority?->sort_by) && $featureProductPriority?->sort_by == 'reviews_count' ? 'checked' : ''}}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('best_rated_first') }}" name="featured_product_priority[sort_by]" value="rating" id="featured-product-sort-by-ratings" {{ isset($featureProductPriority?->sort_by) && $featureProductPriority?->sort_by == 'rating' ? 'checked' : ''}}><span>{{ translate('best_rated_first') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-alphabetic-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_a_to_z') }}" name="featured_product_priority[sort_by]" value="a_to_z" id="featured-product-alphabetic-order" {{ isset($featureProductPriority?->sort_by) && $featureProductPriority?->sort_by == 'a_to_z' ? 'checked' : ''}}><span>{{ translate('from_a_to_z') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-alphabetic-order-reverse"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_z_to_a') }}" name="featured_product_priority[sort_by]" value="z_to_a" id="featured-product-alphabetic-order-reverse" {{ isset($featureProductPriority?->sort_by) && $featureProductPriority?->sort_by == 'z_to_a' ? 'checked' : ''}}><span>{{ translate('from_z_to_a') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_that_are_sold_out') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="featured-product-stock-out-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" name="featured_product_priority[out_of_stock_product]" value="desc" data-parent-class="featured-product" id="featured-product-stock-out-remove" {{ isset($featureProductPriority?->out_of_stock_product) && $featureProductPriority?->out_of_stock_product == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-stock-out-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" name="featured_product_priority[out_of_stock_product]" value="hide" data-parent-class="featured-product" id="featured-product-stock-out-last" {{ isset($featureProductPriority?->out_of_stock_product) && $featureProductPriority?->out_of_stock_product == 'hide' ? 'checked' : ''}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-stock-out-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" name="featured_product_priority[out_of_stock_product]" value="default" data-parent-class="featured-product" id="featured-product-stock-out-default" {{ isset($featureProductPriority?->out_of_stock_product) ? ($featureProductPriority?->out_of_stock_product == 'default' ? 'checked' : '') :'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_of_a_shop_that_is_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="featured-product-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" name="featured_product_priority[temporary_close_sorting]" value="desc" data-parent-class="featured-product" id="featured-product-temporary-close-last" {{ isset($featureProductPriority?->temporary_close_sorting) && $featureProductPriority?->temporary_close_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" name="featured_product_priority[temporary_close_sorting]" value="hide" data-parent-class="featured-product" id="featured-product-temporary-close-remove" {{ isset($featureProductPriority?->temporary_close_sorting) ? ($featureProductPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="featured-product-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" name="featured_product_priority[temporary_close_sorting]" value="default" data-parent-class="featured-product" id="featured-product-temporary-close-default" {{ isset($featureProductPriority?->temporary_close_sorting) ?($featureProductPriority?->temporary_close_sorting == 'default' ? 'checked' : '' ) : 'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
