<x-k.way>
    <x-k.way-to :href="route('admin.deal.clearance-sale.index')" :open="Request::is('admin/deal/clearance-sale')">{{ translate('Manage_Inhouse_Offer') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.deal.clearance-sale.vendor-offers')" :open="Request::is('admin/deal/clearance-sale/vendor-offers')">{{ translate('Manage_Vendor_Offer') }}</x-k.way-to>
    @if ($promotionMarkets->mayChangeWhatEveryMarketShares())
        <x-k.way-to :href="route('admin.deal.clearance-sale.priority-setup')" :open="Request::is('admin/deal/clearance-sale/priority-setup')">{{ translate('priority_setup') }}</x-k.way-to>
    @endif
</x-k.way>
