<x-k.way>
    <x-k.way-to :href="route('admin.deal.clearance-sale.index')" :open="Request::is('admin/deal/clearance-sale')">{{ translate('clearance_of_the_house') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.deal.clearance-sale.vendor-offers')" :open="Request::is('admin/deal/clearance-sale/vendor-offers')">{{ translate('clearance_of_the_shops') }}</x-k.way-to>
    @if ($promotionMarkets->mayChangeWhatEveryMarketShares())
        <x-k.way-to :href="route('admin.deal.clearance-sale.priority-setup')" :open="Request::is('admin/deal/clearance-sale/priority-setup')">{{ translate('order_of_the_last_pieces') }}</x-k.way-to>
    @endif
</x-k.way>
