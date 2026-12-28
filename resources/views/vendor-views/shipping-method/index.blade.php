@extends('layouts.vendor.app')

@section('title', translate('shipping_methods'))

@section('content')
    @php
        $categoriesWithTheirPrice = $allCategoryShippingCost->filter(fn ($item) => $item->category !== null);
        $totalCategoriesWithShipping = $categoriesWithTheirPrice->count();
    @endphp
    <x-k.area name="shop-day" />
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('shipping_methods')" :subtitle="translate('what_a_customer_pays_until_the_parcel_is_at_the_door')">
            <x-slot:actions><x-k.button icon="pin" data-toggle="modal" data-target="#howItWorksModal">{{ translate('delivery_Zone') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <x-k.dialog id="howItWorksModal" size="narrow" scene="pin" :title="translate('delivery_Zone')" :lead="translate('the_platform_chooses_where_parcels_go')">
            <div class="modal-body">
                <ul class="k-zone">
                    <li>{{ translate('you_can_only_delivery_in_added_zip_code_areas_that_has_already_selected_by_admin') }}</li>
                    <li>{{ translate('you_can_only_deliver_orders_to_the_selected_countries_which_admin_selected') }}</li>
                </ul>
            </div>
        </x-k.dialog>

        <section class="k-priced-by" aria-labelledby="shippingCategory-name">
            <h2 id="shippingCategory-name">{{ translate('by_what_is_the_delivery_priced') }}</h2>
            <select class="form-control shipping-type" name="shippingCategory" id="shippingCategory" aria-labelledby="shippingCategory-name">
                <option value="0" selected disabled>{{ translate('select') }}</option>
                <option value="order_wise" {{ $shippingType == 'order_wise' ? 'selected' : '' }}>{{ translate('order_wise') }}</option>
                <option value="category_wise" {{ $shippingType == 'category_wise' ? 'selected' : '' }}>{{ translate('category_wise') }}</option>
                <option value="product_wise" {{ $shippingType == 'product_wise' ? 'selected' : '' }}>{{ translate('product_wise') }}</option>
            </select>
            <x-k.choose for="shippingCategory">
                <x-k.choice value="order_wise" scene="parcel" :more="translate('one_price_for_the_parcel_however_much_is_in_it')">{{ translate('order_wise') }}</x-k.choice>
                <x-k.choice value="product_wise" scene="bottle_full" :more="translate('each_product_carries_the_price_of_its_own_way')">{{ translate('product_wise') }}</x-k.choice>
                <x-k.choice value="category_wise" scene="shelf" :more="translate('everything_of_one_category_pays_the_same')">{{ translate('category_wise') }}</x-k.choice>
            </x-k.choose>
        </section>

        <section id="product_wise_note" class="k-by-product">
            <x-k.scene name="bottle_full" :height="150" />
            <div>
                <h2>{{ translate('the_price_stands_on_each_product') }}</h2>
                <p>{{ translate('go_through_your_products_now_and_then_so_that_each_price_is_still_right') }}</p>
                <x-k.button :href="route('vendor.products.list', ['type' => 'all'])" variant="primary">{{ translate('open_the_products') }}</x-k.button>
            </div>
        </section>

        <div id="order_wise_shipping" class="k-ways">
            <section class="k-ways__there" aria-labelledby="k-ways-name">
                <h2 id="k-ways-name">{{ translate('the_customer_chooses_among') }}</h2>
                @if (count($shippingMethods) == 0)
                    <x-k.empty scene="van" :title="translate('there_is_no_way_to_deliver_yet')" :text="translate('write_the_first_one_and_customers_can_choose_it')" />
                @endif
                <ul>
                    @foreach ($shippingMethods as $method)
                        <li class="{{ $method->status == 1 ? '' : 'is-off' }}">
                            <div class="k-tag">
                                <b dir="auto">{{ $method['title'] }}</b><span dir="auto">{{ $method['duration'] }}</span>
                                <strong>{{ setCurrencySymbol(amount: usdToDefaultCurrency(amount: $method['cost']), currencyCode: getCurrencyCode(type: 'default')) }}</strong>
                            </div>
                            <div class="k-ways__keys">
                                <form action="{{route('vendor.business-settings.shipping-method.update-status')}}" method="post" id="shipping-methods{{ $method['id'] }}-form" class="shipping_methods_form">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $method['id'] }}">
                                    <label class="switcher">
                                        <input type="checkbox" class="switcher_input toggle-switch-message" aria-label="{{ translate('customers_can_choose_it') }}: {{ $method['title'] }}"
                                               id="shipping-methods{{ $method['id'] }}" name="status" value="1"
                                               {{ $method->status == 1 ? 'checked' : '' }}
                                               data-modal-id="toggle-status-modal"
                                               data-toggle-id="shipping-methods{{ $method['id'] }}"
                                               data-on-title="{{ translate('want_to_Turn_ON_This_Shipping_Method') . (session('direction') === 'rtl' ? '؟' : '?') }}"
                                               data-off-title="{{ translate('want_to_Turn_OFF_This_Shipping_Method') . (session('direction') === 'rtl' ? '؟' : '?') }}"
                                               data-on-message="<p>{{ translate('if_you_enable_this_shipping_method_will_be_shown_in_the_user_app_and_website_for_customer_checkout') }}</p>"
                                               data-off-message="<p>{{ translate('if_you_disable_this_shipping_method_will_not_be_shown_in_the_user_app_and_website_for_customer_checkout') }}</p>">
                                        <span class="switcher_control"></span>
                                    </label>
                                </form>
                                <a class="k-round" href="{{ route('vendor.business-settings.shipping-method.update', [$method['id']]) }}" aria-label="{{ translate('edit') }}: {{ $method['title'] }}" data-k-tip="{{ translate('edit') }}"><x-k.icon name="edit" :size="17" /></a>
                                <button type="button" class="k-round delete-data-without-form" aria-label="{{ translate('delete') }}: {{ $method['title'] }}" data-k-tip="{{ translate('delete') }}"
                                        data-action="{{ route('vendor.business-settings.shipping-method.delete') }}" data-id="{{ $method['id'] }}"><x-k.icon name="trash" :size="17" /></button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                {!! $shippingMethods->links() !!}
            </section>
            <form action="{{route('vendor.business-settings.shipping-method.index')}}" method="post" class="k-pane k-ways__new">
                @csrf
                <h2>{{ translate('a_new_way_to_deliver') }}</h2>
                @include('vendor-views.partials._market-of-a-new-row')
                @include('vendor-views.shipping-method._fields', ['method' => null])
                <x-k.button type="submit" variant="primary" class="is-wide">{{ translate('add') }}</x-k.button>
            </form>
        </div>

        <section id="update_category_shipping_cost" class="k-by-category" aria-labelledby="k-by-category-name">
            <header>
                <h2 id="k-by-category-name">{{ translate('category_wise_shipping_cost') }}@if ($totalCategoriesWithShipping > 0) <span class="k-num">{{ $totalCategoriesWithShipping }}</span>@endif</h2>
                <form action="{{ request()->url() }}" method="get" role="search">
                    <div class="k-search">
                        <x-k.icon name="search" :size="15" />
                        <input type="search" name="searchValue" class="k-input" placeholder="{{ translate('Search_by_category_name') }}" aria-label="{{ translate('Search_by_category_name') }}" value="{{ requestString('searchValue') }}">
                    </div>
                </form>
            </header>
            @if ($totalCategoriesWithShipping === 0)
                <x-k.empty scene="search_none" :title="translate('no_category_has_this_name')" />
            @else
                <form action="{{route('vendor.business-settings.category-wise-shipping-cost.index')}}" method="POST">
                    @csrf
                    <ul>
                        @foreach ($categoriesWithTheirPrice as $item)
                            <li>
                                <img src="{{ getStorageImages(path: $item->category->icon_full_url, type: 'backend-category') }}" alt="" width="56" height="66" loading="lazy">
                                <label for="k-category-cost-{{ $item->id }}" dir="auto">{{ $item->category->name }}</label>
                                <input type="hidden" name="ids[]" value="{{ $item->id }}">
                                <span class="k-draw__money">
                                    <input type="number" class="form-control" id="k-category-cost-{{ $item->id }}" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="cost[]" value="{{ usdToDefaultCurrency($item->cost) }}" inputmode="decimal">
                                    <span>{{ getCurrencySymbol(currencyCode: getCurrencyCode(type: 'default')) }}</span>
                                </span>
                                <label class="k-by-category__each">
                                    <span class="switcher"><input type="checkbox" name="multiplyQTY[]" class="switcher_input" value="{{ $item->id }}" {{ $item->multiply_qty == 1 ? 'checked' : '' }}><span class="switcher_control"></span></span>
                                    {{ translate('for_each_piece') }}
                                </label>
                            </li>
                        @endforeach
                    </ul>
                    <x-k.save><button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button></x-k.save>
                </form>
            @endif
        </section>
    </div>
    <span id="get-shipping-type-data" data-action="{{ route('vendor.business-settings.shipping-type.index') }}" data-success="{{ translate('shipping_method_updated_successfully') }}"></span>
    <span id="get-shipping-type-value" data-value="{{ $shippingType }}"></span>
@endsection
@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/shipping-method.js') }}"></script>
@endpush
