@extends('layouts.admin.app')

@section('title', $seller?->shop->name ?? translate("shop_name_not_found"))

@section('content')
    @php $searched = requestString('searchValue'); @endphp
    <x-k.area name="shelf" script />
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        @include('admin-views.vendor.partials._shopline', ['part' => 'review'])

        <div class="k-heard-of">
            @include('admin-views.vendor.partials._liked')
            <x-k.data-view :title="translate('what_its_customers_say')" :count="$reviews->total()" searchName="searchValue" :searchValue="$searched" :searchPlaceholder="translate('Search_Products')">
                @if(count($reviews)==0)
                    <x-k.empty :scene="$searched !== '' ? 'search_none' : 'star'" :title="translate('no_review_found')" :text="$searched === '' ? translate('nobody_has_said_anything_about_its_products_yet') : null">
                        <x-slot:action>@if ($searched !== '') <x-k.button variant="secondary" :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'review'])">{{ translate('clear_all') }}</x-k.button> @endif</x-slot:action>
                    </x-k.empty>
                @else
                    <div class="k-voices">
                        @foreach ($reviews as $review)
                            @include('admin-views.reviews.partials._voice')
                        @endforeach
                    </div>
                @endif
                @if ($reviews->hasPages())
                    <x-slot:pager>{!! $reviews->appends(request()->except('page'))->links() !!}</x-slot:pager>
                @endif
            </x-k.data-view>
        </div>
    </div>

    @foreach($reviews as $review)
        @include("admin-views.reviews._review-modal", ['review' => $review])
    @endforeach
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/new/back-end/js/search-product.js')}}"></script>
@endpush
