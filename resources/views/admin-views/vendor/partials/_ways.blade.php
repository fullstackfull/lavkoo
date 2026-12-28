{{-- The seven parts of the file of a shop; a shop that still waits for approval has only the first. Expects `seller`, `part`. --}}
<x-k.way class="k-dossier__ways" :label="translate('the_file_of_a_shop')">
    <x-k.way-to :href="route('admin.vendors.view', $seller['id'])" :open="$part === 'overview'">{{ translate('shop_overview') }}</x-k.way-to>
    @if ($seller['status'] != 'pending')
        <x-k.way-to :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'order'])" :open="$part === 'order'">{{ translate('orders') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'product'])" :open="$part === 'product'">{{ translate('products') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'transaction'])" :open="$part === 'transaction'">{{ translate('the_book_of_the_shop') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'review'])" :open="$part === 'review'">{{ translate('ratings') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'clearance_sale'])" :open="$part === 'clearance_sale'">{{ translate('clearance_sale') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'setting'])" :open="$part === 'setting'">{{ translate('its_rules') }}</x-k.way-to>
    @endif
</x-k.way>
