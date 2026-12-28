{{-- The categories of the magazine, as the tabs of a box of index cards: a new one in front, those that are kept behind it. --}}
<div class="offcanvas offcanvas-end k-topics" tabindex="-1" id="offcanvasCategory" aria-labelledby="offcanvasCategoryLabel">
    <header class="offcanvas-header">
        <h2 id="offcanvasCategoryLabel">{{ translate('categories_of_the_blog') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </header>
    <div class="offcanvas-body">
        @include("blog::admin-views.blog.category.partials._create-category")
        @include("blog::admin-views.blog.category.partials._edit-category")

        <form action="javascript:" method="POST" id="search-form" class="k-topics__search" role="search">
            @csrf
            <x-k.icon name="search" :size="17" />
            <input id="datatableSearch" type="search" class="form-control" name="searchValue" placeholder="{{ translate('Search_by_Category_Name') }}" aria-label="{{ translate('Search_by_Category_Name') }}">
        </form>
        <div id="categories-table">
            @include("blog::admin-views.blog.category.partials.table-rows")
        </div>
    </div>
    <span id="get-confirm-and-cancel-button-text-for-blog-category-delete" hidden
          data-sure="{{ translate('delete_this_category') }}" data-text="{{ translate('its_articles_stay_without_a_category') }}"
          data-confirm="{{ translate('delete') }}" data-cancel="{{ translate('Cancel') }}"></span>
</div>
