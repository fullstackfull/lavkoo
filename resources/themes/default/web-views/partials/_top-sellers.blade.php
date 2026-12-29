{{-- The sellers the shop puts first, as a street of shop fronts. --}}
<section class="tbs is-home">
    <div class="container">
        @include('theme-sections.partials.heading', ['s' => [], 'head' => ['title' => translate('top_sellers'), 'way' => route('vendors', ['filter' => 'top-vendors']), 'row' => 'ml-home-vendors']])
        <div class="ml-rail ml-vendor-rail ml-vendors--storefront" id="ml-home-vendors">
            @foreach ($topVendorsList as $vendorData)
                @include('theme-sections.partials.vendor-card', [
                    'shop' => $vendorData, 'variant' => 'storefront',
                    'closed' => checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $vendorData) || checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $vendorData),
                ])
            @endforeach
        </div>
    </div>
</section>
