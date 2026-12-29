{{-- Which reviews are shown: when they were written, about which product, by whom and whether the shop shows them. --}}
<form action="{{ route('vendor.reviews.index') }}" method="get">
    @foreach (['searchValue', 'rating', 'answer'] as $kept)
        @if (requestString($kept) !== '')<input type="hidden" name="{{ $kept }}" value="{{ requestString($kept) }}">@endif
    @endforeach
    <div class="offcanvas-sidebar k-sheet k-asks" id="reviewFilterOffcanvas">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="k-reviews-asks-name">
            <header class="offcanvas-header">
                <h2 id="k-reviews-asks-name">{{ translate('which_reviews_do_you_want') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <div class="offcanvas-body">
                <section>
                    <h3>{{ translate('when_was_it_written') }}</h3>
                    <div class="k-asks__period">
                        <label class="k-day"><span>{{ translate('From') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from" id="start-date-time" value="{{ requestString('from') }}" aria-label="{{ translate('from_date') }}"></label>
                        <label class="k-day"><span>{{ translate('To') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="to" id="end-date-time" value="{{ requestString('to') }}" aria-label="{{ translate('to_date') }}"></label>
                    </div>
                </section>
                <section>
                    <h3>{{ translate('about_which_product') }}</h3>
                    <div class="dropdown select-product-search k-seek">
                        <input type="hidden" class="product_id" name="product_id" value="{{ requestString('product_id') }}">
                        <button class="dropdown-toggle select-product-button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" type="button">{{ $product?->nameForItsReader() ?? translate('all_products') }}</button>
                        <div class="dropdown-menu">
                            <input type="search" class="k-input search-product" placeholder="{{ translate('search_product') }}" aria-label="{{ translate('search_product') }}">
                            <div class="search-result-box k-seek__found">
                                @include('vendor-views.partials._search-product', ['products' => $products])
                            </div>
                        </div>
                    </div>
                </section>
                <section>
                    <h3 id="k-reviews-asks-whose">{{ translate('customer') }}</h3>
                    <input type="hidden" id="customer_id" name="customer_id" value="{{ request('customer_id') ? requestString('customer_id') : 'all' }}">
                    <select class="set-customer-value custom-select" aria-labelledby="k-reviews-asks-whose">
                        <option value="all">{{ translate('All_Customer') }}</option>
                        @foreach($customers as $item)
                            <option value="{{ $item['id'] }}" @selected(request('customer_id') == $item['id'])>{{ $item['text'] }}</option>
                        @endforeach
                    </select>
                </section>
                <section>
                    <h3 id="k-reviews-asks-shown">{{ translate('status') }}</h3>
                    <select class="k-select" name="status" aria-labelledby="k-reviews-asks-shown">
                        <option value="">{{ translate('all') }}</option>
                        <option value="1" @selected(isset($status) && $status == 1)>{{ translate('shown_in_the_shop') }}</option>
                        <option value="0" @selected(isset($status) && $status == 0)>{{ translate('hidden') }}</option>
                    </select>
                </section>
            </div>
            <footer class="offcanvas-footer k-asks__end">
                <a class="k-btn k-btn--ghost" href="{{ route('vendor.reviews.index') }}">{{ translate('clear_all') }}</a>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('show_the_reviews') }}</button>
            </footer>
        </div>
    </div>
</form>
