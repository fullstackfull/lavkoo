<details class="k-firsts vendor-product-list" name="what-comes-first" data-k-part="{{ translate('vendor_product_list') }}" data-k-row="vendor_product_list_priority" data-k-by="latest_created">
    <summary>
        <span class="k-wherein k-wherein--shop" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
        <b>{{ translate('vendor_product_list') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="vendor_product_list_priority[custom_sorting_status]=0">{{ translate('newest_first') }}</span>
            <span data-k-when="vendor_product_list_priority[custom_sorting_status]=1" data-k-mirror="vendor_product_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('the_vendor_product_list_is_for_displaying_the_products_which_are_mostly_ordered').', '.translate('_have_good_reviews_&_sorted_alphabetically') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('vendor_product_list') }}">
            <label for="vendor-product-list-default-sorting"><input id="vendor-product-list-default-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('vendor_product_list') }}" data-parent-class="vendor-product-list" data-from="default-sorting" name="vendor_product_list_priority[custom_sorting_status]" value="0" {{ $vendorProductListPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="vendor-product-list-custom-sorting"><input id="vendor-product-list-custom-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[custom_sorting_status]" value="1" data-parent-class="vendor-product-list" data-from="custom-sorting" {{ isset($vendorProductListPriority?->custom_sorting_status) && $vendorProductListPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="vendor_product_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="vendor-list-sort-by-most-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[sort_by]" value="most_order" id="vendor-list-sort-by-most-order" {{ isset($vendorProductListPriority?->sort_by) ? ($vendorProductListPriority?->sort_by == 'most_order' ? 'checked' : '') : 'checked'}}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-sort-by-reviews-count"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_reviewed_first') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[sort_by]" id="vendor-list-sort-by-reviews-count" value="reviews_count" {{ isset($vendorProductListPriority?->sort_by) && $vendorProductListPriority?->sort_by == 'reviews_count' ? 'checked' : ''}}><span>{{ translate('most_reviewed_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-sort-by-ratings"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('best_rated_first') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[sort_by]" id="vendor-list-sort-by-ratings" value="rating" {{ isset($vendorProductListPriority?->sort_by) && $vendorProductListPriority?->sort_by == 'rating' ? 'checked' : ''}}><span>{{ translate('best_rated_first') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-alphabetic-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_a_to_z') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[sort_by]" value="a_to_z" id="vendor-list-alphabetic-order" {{ isset($vendorProductListPriority?->sort_by) && $vendorProductListPriority?->sort_by == 'a_to_z' ? 'checked' : ''}}><span>{{ translate('from_a_to_z') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-alphabetic-order-reverse"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_z_to_a') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[sort_by]" value="z_to_a" id="vendor-list-alphabetic-order-reverse" {{ isset($vendorProductListPriority?->sort_by) && $vendorProductListPriority?->sort_by == 'z_to_a' ? 'checked' : ''}}><span>{{ translate('from_z_to_a') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_that_are_sold_out') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="vendor-list-stock-out-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[out_of_stock_product]" value="desc" data-parent-class="vendor-product-list" id="vendor-list-stock-out-remove" {{ isset($vendorProductListPriority?->out_of_stock_product) && $vendorProductListPriority?->out_of_stock_product == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-stock-out-show"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[out_of_stock_product]" value="hide" data-parent-class="vendor-product-list" id="vendor-list-stock-out-show" {{ isset($vendorProductListPriority?->out_of_stock_product) && $vendorProductListPriority?->out_of_stock_product == 'hide' ? 'checked' : ''}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="vendor-list-stock-out-none"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('vendor_product_list') }}" name="vendor_product_list_priority[out_of_stock_product]" value="default" data-parent-class="vendor-product-list" id="vendor-list-stock-out-none" {{ isset($vendorProductListPriority?->out_of_stock_product) ? ($vendorProductListPriority?->out_of_stock_product == 'default' ? 'checked' : '') :'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
