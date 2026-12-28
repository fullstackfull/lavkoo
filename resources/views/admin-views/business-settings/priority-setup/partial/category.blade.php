<details class="k-firsts category" name="what-comes-first" data-k-part="{{ translate('Category_List_Sorting') }}" data-k-row="category_list_priority" data-k-by="priority">
    <summary>
        <span class="k-wherein k-wherein--list" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
        <b>{{ translate('Category_List_Sorting') }}</b>
        <span class="k-firsts__rule">
            <span data-k-when="category_list_priority[custom_sorting_status]=0">{{ translate('by_the_number_you_gave_them') }}</span>
            <span data-k-when="category_list_priority[custom_sorting_status]=1" data-k-mirror="category_list_priority[sort_by]"></span>
        </span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-firsts__inside">
        <p class="k-firsts__what">{{ translate('the_product_category_list_groups_similar_items_together_arranged_with_the_latest_category_first_and_in_alphabetical_order.') }}</p>
        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('Category_List_Sorting') }}">
            <label for="category-default-sorting"><input id="category-default-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('Category_List_Sorting') }}" name="category_list_priority[custom_sorting_status]" value="0" data-parent-class="category" data-from="default-sorting" {{ $categoryPriority?->custom_sorting_status == 1 ? '' : 'checked' }}>{{ translate('as_the_shop_does_it') }}</label>
            <label for="category-custom-sorting"><input id="category-custom-sorting" class="visually-hidden switcher-input-js" type="radio" data-k-name="{{ translate('Category_List_Sorting') }}" name="category_list_priority[custom_sorting_status]" value="1" data-parent-class="category" data-from="custom-sorting" {{ isset($categoryPriority?->custom_sorting_status) && $categoryPriority?->custom_sorting_status == 1 ? 'checked' : ''}}>{{ translate('as_i_choose') }}</label>
        </div>
        <div class="k-firsts__shelf" data-k-shelf-place></div>
        <div class="k-firsts__own custom-sorting-radio-list" data-k-when="category_list_priority[custom_sorting_status]=1"><div class="k-firsts__choices">
            <fieldset class="k-firsts__ask">
                <legend>{{ translate('who_stands_first') }}</legend>
                <div class="k-chips">
                    <label class="k-chipchoice" for="category-sort-by-latest-created"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('newest_first') }}" data-k-name="{{ translate('Category_List_Sorting') }}" name="category_list_priority[sort_by]" value="latest_created" id="category-sort-by-latest-created" {{ isset($categoryPriority?->sort_by) && $categoryPriority?->sort_by == 'latest_created' ? 'checked' : ''}}><span>{{ translate('newest_first') }}</span></label>
                    <label class="k-chipchoice" for="category-sort-by-first-created"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('oldest_first') }}" data-k-name="{{ translate('Category_List_Sorting') }}" name="category_list_priority[sort_by]" value="first_created" id="category-sort-by-first-created" {{ isset($categoryPriority?->sort_by) && $categoryPriority?->sort_by == 'first_created' ? 'checked' : ''}}><span>{{ translate('oldest_first') }}</span></label>
                    <label class="k-chipchoice" for="category-sort-by-most-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('most_ordered_first') }}" data-k-name="{{ translate('Category_List_Sorting') }}" name="category_list_priority[sort_by]" value="most_order" id="category-sort-by-most-order" {{ isset($categoryPriority?->sort_by) ? ($categoryPriority?->sort_by == 'most_order' ? 'checked' : '') : 'checked'}}><span>{{ translate('most_ordered_first') }}</span></label>
                    <label class="k-chipchoice" for="category-alphabetic-order"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_a_to_z') }}" data-k-name="{{ translate('Category_List_Sorting') }}" name="category_list_priority[sort_by]" value="a_to_z" id="category-alphabetic-order" {{ isset($categoryPriority?->sort_by) && $categoryPriority?->sort_by == 'a_to_z' ? 'checked' : ''}}><span>{{ translate('from_a_to_z') }}</span></label>
                    <label class="k-chipchoice" for="category-alphabetic-order-reverse"><input class="visually-hidden show" type="radio" data-k-says="{{ translate('from_z_to_a') }}" data-k-name="{{ translate('Category_List_Sorting') }}" name="category_list_priority[sort_by]" value="z_to_a" id="category-alphabetic-order-reverse" {{ isset($categoryPriority?->sort_by) && $categoryPriority?->sort_by == 'z_to_a' ? 'checked' : ''}}><span>{{ translate('from_z_to_a') }}</span></label>
                </div>
            </fieldset>
        </div></div>
    </div>
</details>
