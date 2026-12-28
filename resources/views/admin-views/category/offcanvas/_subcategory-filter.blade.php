{{-- What the branches are narrowed by and the order they stand in. Without an order they stand branch by branch. --}}
@php
    $orders = ['' => 'branch_by_branch', 'latest' => 'New_to_Oldest', 'oldest' => 'Oldest_to_New', 'updated' => 'Last_Modify', 'a-z' => 'A - Z', 'z-a' => 'Z - A'];
    $hiddenCount = $filterParentCategories->total() - $filterParentCategories->perPage();
@endphp
<form action="{{ route('admin.sub-category.view') }}" method="GET">
    @if (requestString('searchValue') !== '')<input type="hidden" name="searchValue" value="{{ requestString('searchValue') }}">@endif
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="offcanvasSubCatFilter" aria-labelledby="offcanvasSubCatFilterLabel">
        <header class="offcanvas-header">
            <h2 id="offcanvasSubCatFilterLabel">{{ translate('which_sub_categories_do_you_want') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </header>
        <div class="offcanvas-body">
            <section>
                <h3>{{ translate('under_which_category') }}</h3>
                <div class="k-asks__chips" id="load-more-categories-view">
                    @include('admin-views.category.offcanvas._parent-categories')
                </div>
                @if ($hiddenCount > 0)
                    <button type="button" class="k-btn k-btn--ghost load-more-parent-categories" data-route="{{ route('admin.sub-category.load-more-categories') }}">{{ translate('See_More') }}</button>
                @endif
            </section>
            <section>
                <h3>{{ translate('in_which_order') }}</h3>
                <div class="k-asks__chips" role="radiogroup" aria-label="{{ translate('Sorting') }}">
                    @foreach ($orders as $order => $name)
                        <label for="sort-by-{{ $order }}"><input type="radio" name="sort_by" id="sort-by-{{ $order }}" value="{{ $order }}" {{ requestString('sort_by') === $order ? 'checked' : '' }}><span>{{ translate($name) }}</span></label>
                    @endforeach
                </div>
            </section>
        </div>
        <footer class="offcanvas-footer k-asks__end">
            <a class="k-btn k-btn--secondary" href="{{ route('admin.sub-category.view') }}">{{ translate('Reset_Filter') }}</a>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('Apply') }}</button>
        </footer>
    </div>
</form>
