@use('App\Services\Storefront\LonePage')
{{-- The product that had this address was deleted: the page of an address where nothing lives, in words of its own, and the shelf the product stood on. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('this_product_is_no_longer_sold')" scene="bottle_empty" shape="lens" code="410">
    <p>{{ translate('look_for_another_one_or_choose_from_the_ones_like_it') }}</p>
    @includeWhen(Route::has('products'), 'errors.partials._search-the-shop')
    <x-slot:do>
        <x-lk.button kind="line" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
    <x-slot:more>@include('errors.partials._products-beside', ['heading' => translate('similar_products')])</x-slot:more>
</x-lk.lone>
