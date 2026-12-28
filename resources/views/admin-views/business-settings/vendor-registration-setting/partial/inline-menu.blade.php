{{-- The page that invites shops, drawn in small: its five parts in the order they stand there. A press opens a part to be written; one that visitors do not see is an outline. --}}
@php
    $parts = app(\App\Services\VendorRegistrationSettingService::class)->partsOnThePage();
    $chapters = [
        ['part' => 'index', 'name' => translate('header'), 'href' => route('admin.pages-and-media.vendor-registration-settings.index'), 'open' => Request::is('admin/pages-and-media/vendor-registration-settings/index')],
        ['part' => 'with-us', 'name' => translate('why_Sell_With_Us'), 'href' => route('admin.pages-and-media.vendor-registration-settings.with-us'), 'open' => Request::is('admin/pages-and-media/vendor-registration-settings/with-us')],
        ['part' => 'business-process', 'name' => translate('business_Process'), 'href' => route('admin.pages-and-media.vendor-registration-settings.business-process'), 'open' => Request::is('admin/pages-and-media/vendor-registration-settings/business-process')],
        ['part' => 'download-app', 'name' => translate('download_App'), 'href' => route('admin.pages-and-media.vendor-registration-settings.download-app'), 'open' => Request::is('admin/pages-and-media/vendor-registration-settings/download-app')],
        ['part' => 'faq', 'name' => translate('FAQ'), 'href' => route('admin.pages-and-media.vendor-registration-settings.faq'), 'open' => Request::is('admin/pages-and-media/vendor-registration-settings/faq')],
    ];
@endphp
<x-k.page-header :title="translate('vendor_registration')" :subtitle="translate('the_page_where_a_seller_decides_to_open_a_shop_with_you')">
    <x-slot:actions>
        <x-k.button icon="external" :href="route('vendor.auth.registration.index')" target="_blank" rel="noopener">{{ translate('see_the_page') }}</x-k.button>
    </x-slot:actions>
</x-k.page-header>
<nav class="k-invite__page" aria-label="{{ translate('the_parts_of_the_page') }}">
    @foreach ($chapters as $chapter)
        <a href="{{ $chapter['href'] }}" @class(['k-invite__part', 'k-invite__part--' . $chapter['part'], 'is-off' => !$parts[$chapter['part']]]) @if ($chapter['open']) aria-current="page" @endif>
            <i aria-hidden="true"><b></b><b></b><b></b></i>
            <span>{{ $chapter['name'] }}</span>
            @unless ($parts[$chapter['part']])<small>{{ translate('hidden') }}</small>@endunless
        </a>
    @endforeach
</nav>
