@use('App\Services\Storefront\LonePage')
{{-- Nothing lives at this address: the lens finds nothing, and the search is offered at once. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('page_Not_found')" scene="bottle_empty" shape="lens" code="404">
    <p>{{ translate('the_address_may_be_mistyped_or_the_page_has_moved') }}</p>
    @if (!LonePage::panel() && Route::has('products'))
        <form class="lk-lone__search" action="{{ route('products') }}" role="search">
            <x-lk.icon name="search" /><input type="search" name="name" placeholder="{{ translate('search_for_items') }}" aria-label="{{ translate('search_for_items') }}" autocomplete="off" required>
            <input type="hidden" name="data_from" value="search"><input type="hidden" name="page" value="1"><input type="hidden" name="global_search_input" value="1">
            <x-lk.button kind="main" type="submit">{{ translate('search') }}</x-lk.button>
        </form>
    @endif
    <x-slot:do>
        <x-lk.button kind="line" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
</x-lk.lone>
