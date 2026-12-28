{{-- What the list of the customers can be narrowed to. An ordinary GET form, so that a narrowed list can be sent to somebody else as an address. --}}
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasCustomersFilter" aria-labelledby="offcanvasCustomersFilterLabel">
    <form action="{{ url()->current() }}" method="GET" class="k-own-filter">
        @foreach (['searchValue', 'buys'] as $kept)
            @if (requestString($kept))<input type="hidden" name="{{ $kept }}" value="{{ requestString($kept) }}">@endif
        @endforeach
        <div class="offcanvas-header">
            <h3 id="offcanvasCustomersFilterLabel">{{ translate('Filter') }}</h3>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="17" /></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-own-filter__part">
                <x-k.field :label="translate('Order_Date')" name="order_date" :hint="translate('customers_who_placed_an_order_in_these_days')">
                    <input type="text" id="order_date" name="order_date"
                           class="k-input js-daterangepicker-with-range cursor-pointer"
                           value="{{ requestString('order_date') }}" placeholder="{{ translate('Select_Date') }}"
                           autocomplete="off" readonly>
                </x-k.field>
                <x-k.field :label="translate('Customer_Joining_Date')" name="customer_joining_date">
                    <input type="text" id="customer_joining_date" name="customer_joining_date"
                           class="k-input js-daterangepicker-with-range cursor-pointer"
                           value="{{ requestString('customer_joining_date') }}" placeholder="{{ translate('Select_Date') }}"
                           autocomplete="off" readonly>
                </x-k.field>
            </div>
            <div class="k-own-filter__part">
                <x-k.field :label="translate('Customer_Status')" name="is_active">
                    <select id="is_active" class="k-select set-filter" name="is_active">
                        <option value="" {{ request('is_active') === '' ? 'selected' : '' }}>{{ translate('All') }}</option>
                        <option value="1" {{ request('is_active') === '1' ? 'selected' : '' }}>{{ translate('Active') }}</option>
                        <option value="0" {{ request('is_active') === '0' ? 'selected' : '' }}>{{ translate('blocked') }}</option>
                    </select>
                </x-k.field>
            </div>
            <div class="k-own-filter__part">
                <x-k.field :label="translate('Sort_By')" name="sort_by">
                    <select id="sort_by" class="k-select" name="sort_by">
                        <option value="" {{ is_null(request('sort_by')) ? 'selected' : '' }}>{{ translate('Select_Customer_sorting_order') }}</option>
                        <option value="order_amount" {{ request('sort_by') === 'order_amount' ? 'selected' : '' }}>{{ translate('Sort_By_Order_Amount') }}</option>
                        <option value="asc" {{ request('sort_by') === 'asc' ? 'selected' : '' }}>{{ translate('Sort_By_Oldest') }}</option>
                        <option value="desc" {{ request('sort_by') === 'desc' ? 'selected' : '' }}>{{ translate('Sort_By_Newest') }}</option>
                    </select>
                </x-k.field>
                <x-k.field :label="translate('Choose_First')" name="choose_first" :hint="translate('only_so_many_from_the_top_of_the_list')">
                    <input type="number" id="choose_first" class="k-input" min="1"
                           value="{{ requestString('choose_first') }}" name="choose_first"
                           placeholder="{{ translate('Ex') }} : 100">
                </x-k.field>
            </div>
        </div>
        <div class="offcanvas-footer">
            <x-k.button variant="secondary" :href="route('admin.customer.list')">{{ translate('reset') }}</x-k.button>
            <x-k.button variant="primary" type="submit">{{ translate('Filter') }}</x-k.button>
        </div>
    </form>
</div>
