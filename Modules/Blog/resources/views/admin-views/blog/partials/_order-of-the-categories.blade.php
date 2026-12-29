{{-- In which order the categories stand over the articles. The marks at the edge of the page beside it follow every choice; the class brand is what the shared switch of two answers looks for. --}}
<form action="{{ route('admin.blog.priority-setup.index') }}" method="post" class="k-order__ask brand" data-k-order-form="blog_category_list_priority">
    @csrf
    <input type="hidden" name="type" value="blog_category_list_priority">
    <h2>{{ translate('which_category_comes_first') }}</h2>
    <p>{{ translate('they_stand_in_one_line_over_the_articles') }}</p>

    <label class="k-order__way">
        <input type="checkbox" class="switcher_input switcher-input-js" name="default_sorting_status" value="1" data-parent-class="brand" data-from="default-sorting" {{ !isset($blogCategoryPriority['default_sorting_status']) || $blogCategoryPriority['default_sorting_status'] == 1 ? 'checked' : '' }}>
        <span class="k-order__bead" aria-hidden="true"></span>
        <span><b>{{ translate('leave_it_to_the_shop') }}</b><small>{{ translate('the_most_opened_first_then_the_newest') }}</small></span>
    </label>
    <label class="k-order__way">
        <input type="checkbox" class="switcher_input switcher-input-js" name="custom_sorting_status" value="1" data-parent-class="brand" data-from="custom-sorting" {{ isset($blogCategoryPriority['custom_sorting_status']) && $blogCategoryPriority['custom_sorting_status'] == 1 ? 'checked' : '' }}>
        <span class="k-order__bead" aria-hidden="true"></span>
        <span><b>{{ translate('an_order_of_your_own') }}</b></span>
    </label>

    <div class="custom-sorting-radio-list {{isset($blogCategoryPriority['custom_sorting_status']) && $blogCategoryPriority['custom_sorting_status'] == 1 ? '' : 'd--none'}}">
        <div class="k-order__own">
            <div>
                <input type="radio" class="show form-check-input" name="sort_by" value="most_clicked" id="blog-category-sort-by-most-clicked" {{ !isset($blogCategoryPriority['sort_by']) || $blogCategoryPriority['sort_by'] == 'most_clicked' ? 'checked' : '' }}>
                <label for="blog-category-sort-by-most-clicked">{{ translate('the_most_opened_first') }}</label>
            </div>
            <div>
                <input type="radio" class="show form-check-input" name="sort_by" value="a_to_z" id="blog-category-alphabetic-order" {{ isset($blogCategoryPriority['sort_by']) && $blogCategoryPriority['sort_by'] == 'a_to_z' ? 'checked' : '' }}>
                <label for="blog-category-alphabetic-order">{{ translate('from_the_first_letter_to_the_last') }}</label>
            </div>
            <div>
                <input type="radio" class="show form-check-input" name="sort_by" value="z_to_a" id="blog-category-alphabetic-order-reverse" {{ isset($blogCategoryPriority['sort_by']) && $blogCategoryPriority['sort_by'] == 'z_to_a' ? 'checked' : '' }}>
                <label for="blog-category-alphabetic-order-reverse">{{ translate('from_the_last_letter_to_the_first') }}</label>
            </div>
        </div>
    </div>
    <button type="submit" class="btn btn-primary">{{ translate('keep_this_order') }}</button>
</form>
