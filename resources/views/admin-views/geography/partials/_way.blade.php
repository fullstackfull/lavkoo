{{-- The pages of «Addresses and shipping matching». Expects $active: directory | import. --}}
<x-k.way class="k-world__way" :label="translate('pages_of_this_section')">
    <x-k.way-to :href="route('admin.geography.directory.index')" :open="$active === 'directory'">{{ translate('places_tab_directory') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.geography.import.index')" :open="$active === 'import'">{{ translate('places_tab_import') }}</x-k.way-to>
    @if (Route::has('admin.fulfillment-providers.places.index') && getWebConfig(name: 'carrier_places_status'))
        @foreach (['carriers', 'matching', 'questions', 'orders', 'simulation', 'log'] as $one)
            <x-k.way-to :href="route('admin.fulfillment-providers.places.index', ['tab' => $one])">{{ translate('places_tab_' . $one) }}</x-k.way-to>
        @endforeach
    @endif
</x-k.way>
