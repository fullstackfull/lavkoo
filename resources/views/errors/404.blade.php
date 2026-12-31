@use('App\Services\Storefront\LonePage')
{{-- Nothing lives at this address: the lens finds nothing, and the search is offered at once. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('page_Not_found')" scene="bottle_empty" shape="lens" code="404">
    <p>{{ translate('the_address_may_be_mistyped_or_the_page_has_moved') }}</p>
    @if (!LonePage::panel() && Route::has('products'))
        @include('errors.partials._search-the-shop')
    @endif
    <x-slot:do>
        <x-lk.button kind="line" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
    <x-slot:more>@include('errors.partials._products-beside', ['heading' => translate('you_may_also_like')])</x-slot:more>
</x-lk.lone>
