@extends('layouts.admin.app')

@section('title', $seller?->shop->name ?? translate("shop_name_not_found"))

@section('content')
    @php $searched = requestString('searchValue'); @endphp
    <x-k.area name="shelf" script />
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        @include('admin-views.vendor.partials._shopline', ['part' => 'product'])

        <x-k.data-view :title="translate('what_stands_on_its_shelves')" :count="$products->total()" searchName="searchValue" :searchValue="$searched" :searchPlaceholder="translate('Search_Products')">
            @if(count($products)==0)
                <x-k.empty :scene="$searched !== '' ? 'search_none' : 'shelf'" :title="translate('no_product_found')" :text="$searched === '' ? translate('the_products_of_this_shop_stand_here') : null">
                    <x-slot:action>@if ($searched !== '') <x-k.button variant="secondary" :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'product'])">{{ translate('clear_all') }}</x-k.button> @endif</x-slot:action>
                </x-k.empty>
            @else
                <ul class="k-rack">
                    @foreach($products as $product)
                        @include('admin-views.vendor.partials._ware', ['money' => productMoney(product: $product, amount: $product['unit_price'])])
                    @endforeach
                </ul>
            @endif

            @if ($products->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }} <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $products->total() }}</span>
                    </span>
                    <div>{!! $products->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
