{{-- What dresses the shop and for whom: each entry is a screen that works today (§69). --}}
<x-k.way :label="translate('commerce_experience')">
    <x-k.way-to :href="route('admin.commerce.campaigns.index')" :open="($current ?? '') === 'campaigns'">{{ translate('campaigns') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.commerce.collections.index')" :open="($current ?? '') === 'collections'">{{ translate('product_collections') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.commerce.segments.index')" :open="($current ?? '') === 'segments'">{{ translate('customer_segments') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.commerce.experiments.index')" :open="($current ?? '') === 'experiments'">{{ translate('experiments') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.app-builder.index')">{{ translate('app_builder') }}</x-k.way-to>
</x-k.way>
