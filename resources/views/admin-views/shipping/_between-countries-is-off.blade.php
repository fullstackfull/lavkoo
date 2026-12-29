{{-- What a page about selling from one country into another says in a shop of one country. Expects `title`: the page's own name. --}}
@use('App\Services\Storefront\StorefrontPermissionService')
<div class="content container-fluid">
    <x-k.page-header :title="$title" />
    @include('admin-views.partials._session-answer')
    <x-k.empty scene="rings_apart" :title="translate('the_shop_sells_in_one_country')" :text="translate('there_is_nothing_to_set_between_countries_until_the_shop_sells_in_several')">
        @if (StorefrontPermissionService::canOpenTheScreens())
            <x-slot:action><x-k.button icon="globe" :href="route('admin.storefronts.index')">{{ translate('selling_in_several_countries') }}</x-k.button></x-slot:action>
        @endif
    </x-k.empty>
</div>
