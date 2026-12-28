<x-k.way>
    <x-k.way-to :href="route('admin.report.admin-earning', ['date_type' => 'this_year'])" :open="Request::is('admin/report/admin-earning')">{{translate('admin_Earning')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.report.vendor-earning', ['date_type' => 'this_year'])" :open="Request::is('admin/report/vendor-earning')">{{translate('vendor_Earning')}}</x-k.way-to>
</x-k.way>
