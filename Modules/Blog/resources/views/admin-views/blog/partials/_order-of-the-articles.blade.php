{{-- Which article a reader meets first. The first page beside it follows every choice; the class vendor-list is what the shared switch of two answers looks for. --}}
<form action="{{ route('admin.blog.priority-setup.index') }}" method="post" class="k-order__ask vendor-list" data-k-order-form="blog_list_priority">
    @csrf
    <input type="hidden" name="type" value="blog_list_priority">
    <h2>{{ translate('which_article_comes_first') }}</h2>
    <p>{{ translate('on_the_first_page_of_the_blog_and_in_every_category') }}</p>

    <label class="k-order__way">
        <input type="checkbox" class="switcher_input switcher-input-js" name="default_sorting_status" value="1" data-parent-class="vendor-list" data-from="default-sorting" {{ !isset($blogPriority['default_sorting_status']) || $blogPriority['default_sorting_status'] == 1 ? 'checked' : '' }}>
        <span class="k-order__bead" aria-hidden="true"></span>
        <span><b>{{ translate('leave_it_to_the_shop') }}</b><small>{{ translate('the_oldest_article_first') }}</small></span>
    </label>
    <label class="k-order__way">
        <input type="checkbox" class="switcher_input switcher-input-js" name="custom_sorting_status" value="1" data-parent-class="vendor-list" data-from="custom-sorting" {{ isset($blogPriority['custom_sorting_status']) && $blogPriority['custom_sorting_status'] == 1 ? 'checked' : '' }}>
        <span class="k-order__bead" aria-hidden="true"></span>
        <span><b>{{ translate('an_order_of_your_own') }}</b></span>
    </label>

    <div class="custom-sorting-radio-list {{isset($blogPriority['custom_sorting_status']) && $blogPriority['custom_sorting_status'] == 1 ? '' : 'd--none'}}">
        <div class="k-order__own">
            <div>
                <input type="radio" class="show form-check-input" name="sort_by" value="most_clicked" id="blog-list-sort-by-most-clicked" {{ !isset($blogPriority['sort_by']) || $blogPriority['sort_by'] == 'most_clicked' ? 'checked' : '' }}>
                <label for="blog-list-sort-by-most-clicked">{{ translate('the_most_read_first') }}</label>
            </div>
            <div>
                <input type="radio" class="show form-check-input" name="sort_by" value="a_to_z" id="blog-list-alphabetic-order" {{ isset($blogPriority['sort_by']) && $blogPriority['sort_by'] == 'a_to_z' ? 'checked' : '' }}>
                <label for="blog-list-alphabetic-order">{{ translate('from_the_first_letter_to_the_last') }}</label>
            </div>
            <div>
                <input type="radio" class="show form-check-input" name="sort_by" value="z_to_a" id="blog-list-alphabetic-order-reverse" {{ isset($blogPriority['sort_by']) && $blogPriority['sort_by'] == 'z_to_a' ? 'checked' : '' }}>
                <label for="blog-list-alphabetic-order-reverse">{{ translate('from_the_last_letter_to_the_first') }}</label>
            </div>
        </div>
    </div>
    <button type="submit" class="btn btn-primary">{{ translate('keep_this_order') }}</button>
</form>
