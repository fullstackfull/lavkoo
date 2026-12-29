<form action="{{ url()->current() }}" method="GET">
    @foreach (['searchValue', 'rating', 'answer'] as $kept)
        @if (requestString($kept) !== '')<input type="hidden" name="{{ $kept }}" value="{{ requestString($kept) }}">@endif
    @endforeach
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="reviewFilterOffcanvas" aria-labelledby="reviewFilterOffcanvasLabel">
        <div class="offcanvas-header">
            <h3 id="reviewFilterOffcanvasLabel">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            <section class="date-filter-wrapper k-asks__days">
                <label for="review-days">{{ translate('period') }}</label>
                <select id="review-days" class="k-select date-type-select">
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
                <span class="k-asks__of">{{ translate('products') }}</span>
                <div class="dropdown select-product-search k-seek">
                    <input type="hidden" class="product_id" name="product_id" value="{{ requestString('product_id') }}">
                    <button class="dropdown-toggle select-product-button" data-bs-toggle="dropdown" data-bs-auto-close="outside" type="button">{{ $product?->nameForItsReader() ?? translate('select_Product') }}</button>
                    <div class="dropdown-menu">
                        <input type="search" class="k-input search-product" placeholder="{{ translate('search_product') . '...' }}" aria-label="{{ translate('search_product') }}">
                        <div class="search-result-box k-seek__found">
                            @include('admin-views.partials._search-product',['products' => $products])
                        </div>
                    </div>
                </div>

                <span class="k-asks__of">{{ translate('vendor') }}</span>
                <div class="dropdown select-vendor-search k-seek">
                    <input type="hidden" class="vendor_id" name="vendor_id" value="{{ requestString('vendor_id') }}">
                    <button class="dropdown-toggle select-vendor-button" data-bs-toggle="dropdown" data-bs-auto-close="outside" type="button">
                        @if(request('vendor_id') != null)
                            {{ request('vendor_id') == 0 ? getInHouseShopConfig(key: 'name') : ($vendor?->name ?? translate('select_Vendor')) }}
                        @else
                            {{ translate('select_Vendor') }}
                        @endif
                    </button>
                    <div class="dropdown-menu">
                        <input type="search" data-route="{{ route('admin.reviews.search-vendor') }}" class="k-input search-review-vendor" placeholder="{{ translate('search_vendor') . '...' }}" aria-label="{{ translate('search_vendor') }}">
                        <div class="search-review-vendor-result-box k-seek__found">
                            @include('admin-views.reviews._review-vendors', ['shopList' => $shopList])
                        </div>
                    </div>
                </div>

                <label for="review-customer">{{ translate('customer') }}</label>
                <select id="review-customer" name="customer_id" class="custom-select" data-choices="customers">
                    @foreach($customers as $customer)
                        <option value="{{ $customer['id'] }}"
                            {{ (request('customer_id', 'all') === (string) $customer['id']) ? 'selected' : '' }}>
                            {{ $customer['text'] }}
                        </option>
                    @endforeach
                </select>

                <label for="review-status">{{ translate('status') }}</label>
                <select id="review-status" class="k-select" name="status">
                    <option value="">{{ translate('all') }}</option>
                    <option value="1" {{ !is_null($status) && $status == 1 ? 'selected' : '' }}>{{ translate('shown_in_the_shop') }}</option>
                    <option value="0" {{ !is_null($status) && $status == 0 ? 'selected' : '' }}>{{ translate('hidden') }}</option>
                </select>
            </section>
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <a href="{{ route('admin.reviews.list') }}" class="k-btn k-btn--secondary">{{ translate('Clear_Filter') }}</a>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('Apply') }}</button>
        </div>
    </div>
</form>
