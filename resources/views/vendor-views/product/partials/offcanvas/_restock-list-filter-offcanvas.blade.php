{{-- What narrows the slips: the days they were asked for in, the brand, the category. --}}
<form action="{{ url()->current() }}" method="GET">
    @foreach (['searchValue', 'sort'] as $kept)
        @if (requestString($kept) !== '')<input type="hidden" name="{{ $kept }}" value="{{ requestString($kept) }}">@endif
    @endforeach
    <div class="offcanvas-sidebar k-asks" id="offcanvasRestockFilter">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasRestockFilterLabel">
            <div class="offcanvas-header">
                <h3 id="offcanvasRestockFilterLabel">{{ translate('which_products_do_you_want') }}</h3>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            </div>
            <div class="offcanvas-body">
                <section class="k-asks__days">
                    <label for="start-date-time">{{ translate('Start_Date') }}</label>
                    <input type="date" name="from" id="start-date-time" value="{{ requestString('from') }}" class="k-input">
                    <label for="end-date-time">{{ translate('End_Date') }}</label>
                    <input type="date" name="to" id="end-date-time" value="{{ requestString('to') }}" class="k-input">
                </section>
                <section class="k-asks__days">
                    <label for="restock-brand">{{ translate('Brand') }}</label>
                    <select id="restock-brand" class="k-select" name="brand_id">
                        <option value="">{{ translate('All') }}</option>
                        @foreach ($brands as $brand)<option value="{{ $brand['id'] }}" @selected((string) $brand['id'] === requestString('brand_id'))>{{ $brand->default_name }}</option>@endforeach
                    </select>
                    <label for="restock-category">{{ translate('Category') }}</label>
                    <select id="restock-category" class="k-select" name="category_id">
                        <option value="">{{ translate('All') }}</option>
                        @foreach ($categories as $category)<option value="{{ $category['id'] }}" @selected((string) $category['id'] === requestString('category_id'))>{{ $category->default_name }}</option>@endforeach
                    </select>
                </section>
            </div>
            <div class="offcanvas-footer k-asks__foot">
                <a class="k-btn k-btn--secondary" href="{{ url()->current() }}">{{ translate('clear_all') }}</a>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show_them') }}</button>
            </div>
        </div>
    </div>
</form>
