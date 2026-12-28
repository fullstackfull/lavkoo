@php
    use App\Enums\ViewPaths\Admin\VendorRegistrationSetting;
@endphp
<div class="mb-3 mb-sm-4">
    <h1 class="mb-0">
        {{translate('vendor_registration')}}
    </h1>
</div>

<x-k.way>
    <x-k.way-to :href="route('admin.pages-and-media.vendor-registration-settings.index')" :open="Request::is('admin/pages-and-media/vendor-registration-settings/index')">{{translate('header')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.pages-and-media.vendor-registration-settings.with-us')" :open="Request::is('admin/pages-and-media/vendor-registration-settings/with-us')">{{translate('why_Sell_With_Us')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.pages-and-media.vendor-registration-settings.business-process')" :open="Request::is('admin/pages-and-media/vendor-registration-settings/business-process')">{{translate('business_Process')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.pages-and-media.vendor-registration-settings.download-app')" :open="Request::is('admin/pages-and-media/vendor-registration-settings/download-app')">{{translate('download_App')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.pages-and-media.vendor-registration-settings.faq')" :open="Request::is('admin/pages-and-media/vendor-registration-settings/faq')">{{translate('FAQ')}}</x-k.way-to>
</x-k.way>
