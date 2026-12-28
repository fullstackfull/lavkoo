<x-k.way>
    <x-k.way-to :href="route('admin.third-party.ai-setting.index')" :open="Request::is('admin/third-party/ai-setting')">{{ translate('AI_Configuration') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.third-party.ai-setting.vendors-usage-limits')" :open="Request::is('admin/third-party/ai-setting/vendors-usage-limits')">{{ translate('Setup_AI_Usage_Limit_For_Vendors') }}</x-k.way-to>
    @if (getCheckAddonPublishedStatus(moduleName: 'Auction'))
        <x-k.way-to :href="route('admin.third-party.ai-setting.customers-usage-limits')" :open="Request::is('admin/third-party/ai-setting/customers-usage-limits')">{{ translate('Setup_AI_Usage_Limit_For_Customers') }}</x-k.way-to>
    @endif
</x-k.way>
