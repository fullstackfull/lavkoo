<form action="{{ url()->current() }}" method="GET">
    @foreach (['searchValue', 'sort'] as $kept)
        @if (requestString($kept) !== '')<input type="hidden" name="{{ $kept }}" value="{{ requestString($kept) }}">@endif
    @endforeach
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="offcanvasRestockFilter" aria-labelledby="offcanvasRestockFilterLabel">
        <div class="offcanvas-header">
            <h3 id="offcanvasRestockFilterLabel">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            <section class="date-filter-wrapper k-asks__days">
                <label for="restock-days">{{ translate('Show_Data') }}</label>
                <select id="restock-days" class="k-select date-type-select">
                    <option value="">{{ translate('All_Time') }}</option>
                    <option value="custom" @selected(requestString('from') !== '' || requestString('to') !== '')>{{ translate('Custom_date') }}</option>
                </select>
                <div class="custom-date-div d--none">
                    <label for="start-date-time">{{ translate('Start_Date') }}</label>
                    <input type="date" name="from" id="start-date-time" value="{{ requestString('from') }}" class="k-input">
                </div>
                <div class="custom-date-div d--none">
                    <label for="end-date-time">{{ translate('End_Date') }}</label>
                    <input type="date" name="to" id="end-date-time" value="{{ requestString('to') }}" class="k-input">
                </div>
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
            <a class="k-btn k-btn--secondary" href="{{ url()->current() }}">{{ translate('Clear_Filter') }}</a>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('Apply') }}</button>
        </div>
    </div>
</form>
