{{-- The pages of the channels, side by side. Expects $here: the last part of the route's name; optional $attentionWaiting. --}}
<x-k.way class="k-quay__way" :label="translate('Sales_Channels')">
    <x-k.way-to :href="route('admin.sales-channels.index')" :open="$here === 'index'">{{ translate('Channels_Hub') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.sales-channels.attention')" :open="$here === 'attention'">{{ translate('Needs_A_Person') }}@if (($attentionWaiting ?? 0) > 0)<b class="k-quay__count k-num">{{ $attentionWaiting }}</b>@endif</x-k.way-to>
    <x-k.way-to :href="route('admin.sales-channels.orders.index')" :open="$here === 'orders'">{{ translate('Unified_Orders') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.sales-channels.products.index')" :open="$here === 'products'">{{ translate('Products_&_Channels') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.sales-channels.inventory.index')" :open="$here === 'inventory'">{{ translate('Stock_by_Location') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.sales-channels.routing.index')" :open="$here === 'routing'">{{ translate('Dynamic_Routing') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.sales-channels.taxonomy.index')" :open="$here === 'taxonomy'">{{ translate('Channel_Taxonomy') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.sales-channels.logs.index')" :open="$here === 'logs'">{{ translate('Channel_API_Logs') }}</x-k.way-to>
</x-k.way>
