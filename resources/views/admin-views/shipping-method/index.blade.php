@use('App\Utils\Helpers')
@extends('layouts.admin.app')

@section('title', translate('Shipping_Method'))

@section('content')
    @php($shippingMethod = getWebConfig('shipping_method'))
    @php($shippingType = isset($adminShipping) ? $adminShipping['shipping_type'] : 'order_wise')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')
        @include('admin-views.shipping-method.partials._who-carries')

        <div id="order_wise_shipping" @if ($shippingType !== 'order_wise') style="display: none" @endif>
            <header class="k-ways__head">
                <div>
                    <h2>{{ translate('the_ways_a_customer_chooses_from') }} <span class="k-tab__count k-num">{{ $shippingMethods->total() }}</span></h2>
                    <p>{{ translate('a_road_is_as_long_as_its_days_and_its_price_stands_at_the_end') }}</p>
                </div>
                <form action="{{route('admin.business-settings.shipping-method.index')}}" method="get" role="search">
                    <div class="k-search">
                        <x-k.icon name="search" :size="15" />
                        <input type="search" name="order_search" class="k-input" placeholder="{{ translate('Search_by_title') }}" aria-label="{{ translate('Search_by_title') }}" value="{{ requestString('order_search') }}">
                    </div>
                </form>
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('new_way_of_sending') }}</x-k.button>
            </header>
            <x-k.maker :open="$errors->any()">@include('admin-views.shipping-method.partials._new')</x-k.maker>
            @if (count($shippingMethods) == 0)
                @if (requestString('order_search'))
                    <x-k.empty scene="search_none" :title="translate('nothing_by_this_name')">
                        <x-slot:action><x-k.button :href="route('admin.business-settings.shipping-method.index')">{{ translate('show_all') }}</x-k.button></x-slot:action>
                    </x-k.empty>
                @else
                    <x-k.empty scene="van" :title="translate('no_way_of_sending_yet')" :text="translate('without_one_a_customer_cannot_finish_an_order')">
                        <x-slot:action><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('new_way_of_sending') }}</x-k.button></x-slot:action>
                    </x-k.empty>
                @endif
            @else
                @include('admin-views.shipping-method.partials._ways')
                <div class="k-pager">{{ $shippingMethods->links() }}</div>
            @endif
        </div>

        <div id="update_category_shipping_cost" @if ($shippingType !== 'category_wise') style="display: none" @endif>
            <header class="k-ways__head">
                <div>
                    <h2>{{ translate('what_carrying_costs_in_each_category') }} <span class="k-tab__count k-num">{{ $allCategoryShippingCost->count() }}</span></h2>
                    <p>{{ translate('tick_for_every_piece_and_the_price_is_taken_as_often_as_there_are_pieces') }}</p>
                </div>
                <form action="{{route('admin.business-settings.shipping-method.index')}}" method="get" role="search">
                    <div class="k-search">
                        <x-k.icon name="search" :size="15" />
                        <input type="search" name="category_search" class="k-input" placeholder="{{ translate('Search_by_category_name') }}" aria-label="{{ translate('Search_by_category_name') }}" value="{{ requestString('category_search') }}">
                    </div>
                </form>
            </header>
            @if ($allCategoryShippingCost->isEmpty())
                <x-k.empty :scene="requestString('category_search') ? 'search_none' : 'shelf'" :title="requestString('category_search') ? translate('nothing_by_this_name') : translate('no_category_found')" />
            @else
                @include('admin-views.shipping-method.partials._categories')
            @endif
        </div>

        <div id="product_wise_note" @if ($shippingType !== 'product_wise') style="display: none" @endif>
            <x-k.empty scene="bottle_full" :title="translate('the_price_stands_with_each_product')" :text="translate('please_ensure_that_the_delivery_cost_for_each_product_is_updated_from_the_product_add/update_page.')">
                @if (Helpers::module_permission_check('product_management'))
                    <x-slot:action><x-k.button :href="route('admin.products.list', ['in-house'])" icon="bottle">{{ translate('open_the_products') }}</x-k.button></x-slot:action>
                @endif
            </x-k.empty>
        </div>
    </div>

    @include("layouts.admin.partials.offcanvas._shipping-method")

    <span id="order-wise-shipping-method-delete-content" data-sure="{{ translate('are_you_sure_to_delete_this_order_wise_shipping_method') }}?" data-text="{{ translate('once_deleted') }}, {{ translate('_the_option_will_remove_this_shipping_option_for_selection_during_the_shipping_method_selection_process') }}" data-confirm="{{ translate('yes_delete_it') }}" data-cancel="{{ translate('cancel') }}" aria-hidden="true"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/shipping-method.js') }}"></script>
@endpush
