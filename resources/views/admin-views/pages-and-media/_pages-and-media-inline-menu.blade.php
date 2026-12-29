<x-k.way>
    <x-k.way-to :href="route('admin.pages-and-media.list')" :open="Request::is('admin/pages-and-media/list')">{{ translate('Business_Pages') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.helpTopic.list')" :open="Request::is('admin/helpTopic/index')">{{ translate('FAQ') }}</x-k.way-to>
    @if (Route::has('admin.pages-and-media.features-section'))
        <x-k.way-to :href="route('admin.pages-and-media.features-section')" :open="Request::is('admin/pages-and-media/features-section')">{{ translate('Features_Section') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.pages-and-media.company-reliability')" :open="Request::is('admin/pages-and-media/company-reliability')">{{ translate('Our_Commitments') }}</x-k.way-to>
    @if(function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction') && getWebConfig(name: 'auction_feature_status'))
        <x-k.way-to :href="route('admin.auction.company-reliability')" :open="Request::is('admin/auction/company-reliability')">{{ translate('Auction_Commitments') }}</x-k.way-to>
    @endif
</x-k.way>
