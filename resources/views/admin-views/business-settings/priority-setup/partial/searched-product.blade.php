<details class="k-firsts searched-product" name="what-comes-first" data-k-part="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" data-k-row="searched_product_list_priority" data-k-by="keyword">
    <summary>
        <span class="k-wherein k-wherein--seek" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
        <b>{{ translate('products_List') }} ({{ translate('Search_Bar') }})</b>
        <span class="k-firsts__rule">
            <span data-k-when="searched_product_list_priority[custom_sorting_status]=0">{{ translate('nearest_to_the_word_that_is_looked_for') }}</span>
            <span data-k-when="searched_product_list_priority[custom_sorting_status]=1">{{ translate('nearest_to_the_word_that_is_looked_for') }}</span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('the_product_list_(Search_Bar)_is_the_list_of_those_products_which_appear_during_search_based_on_product_availability') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('products_List') }} ({{ translate('Search_Bar') }})">
            <label for="searched-product-default-sorting"><input id="searched-product-default-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" data-parent-class="searched-product-list" data-from="default-sorting" name="searched_product_list_priority[custom_sorting_status]" value="0" {{ $searchedProductListPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="searched-product-custom-sorting"><input id="searched-product-custom-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" name="searched_product_list_priority[custom_sorting_status]" value="1" data-parent-class="searched-product-list" data-from="custom-sorting" {{ isset($searchedProductListPriority?->custom_sorting_status) && $searchedProductListPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="searched_product_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_that_are_sold_out') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="show-in-last"><input class="visually-hidden show check-box" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" name="searched_product_list_priority[out_of_stock_product]" value="desc" data-parent-class="searched-product-list" id="show-in-last" {{ isset($searchedProductListPriority?->out_of_stock_product) && $searchedProductListPriority?->out_of_stock_product == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="remove-product"><input class="visually-hidden show check-box" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" name="searched_product_list_priority[out_of_stock_product]" value="hide" data-parent-class="searched-product-list" id="remove-product" {{ isset($searchedProductListPriority?->out_of_stock_product) && $searchedProductListPriority?->out_of_stock_product == 'hide' ? 'checked' : ''}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" name="searched_product_list_priority[out_of_stock_product]" value="default" data-parent-class="searched-product-list" id="default" {{ isset($searchedProductListPriority?->out_of_stock_product) ? ($searchedProductListPriority?->out_of_stock_product == 'default' ? 'checked' : '') :'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('products_of_a_shop_that_is_closed_for_a_while') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="searched-product-list-temporary-close-last"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('at_the_end_of_the_list') }}" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" name="searched_product_list_priority[temporary_close_sorting]" value="desc" data-parent-class="searched-product-list" id="searched-product-list-temporary-close-last" {{ isset($searchedProductListPriority?->temporary_close_sorting) && $searchedProductListPriority?->temporary_close_sorting == 'desc' ? 'checked' : ''}}><span>{{ translate('at_the_end_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="searched-product-list-temporary-close-remove"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('left_out_of_the_list') }}" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" name="searched_product_list_priority[temporary_close_sorting]" value="hide" data-parent-class="searched-product-list" id="searched-product-list-temporary-close-remove" {{ isset($searchedProductListPriority?->temporary_close_sorting) ? ($searchedProductListPriority?->temporary_close_sorting == 'hide' ? 'checked' : '') :'checked'}}><span>{{ translate('left_out_of_the_list') }}</span></label>
                    <label class="k-chipchoice" for="searched-product-list-temporary-close-default"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('in_their_place') }}" data-k-name="{{ translate('products_List') }} ({{ translate('Search_Bar') }})" name="searched_product_list_priority[temporary_close_sorting]" value="default" data-parent-class="searched-product-list" id="searched-product-list-temporary-close-default" {{ isset($searchedProductListPriority?->temporary_close_sorting) ?( $searchedProductListPriority?->temporary_close_sorting == 'default' ? 'checked' : '' ) : 'checked'}}><span>{{ translate('in_their_place') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
