{{-- Every shop beside the others, as its home page stands at this moment. One of them opens its calendar. Pass $shops: market => its campaigns. --}}
@php
    use App\Services\Commerce\CampaignCalendar;
    use App\Services\Storefront\StorefrontChoice;
@endphp
<section class="k-pane k-night k-stage k-street" aria-label="{{ translate('what_hangs_in_the_shops_today') }}">
    <header><h2>{{ translate('what_hangs_in_the_shops_today') }}</h2><p>{{ translate('open_a_shop_to_see_its_days') }}</p></header>
    <ul>
        @foreach ($shops as $shop => $campaignsOfTheShop)
            @php $counted = CampaignCalendar::count(campaigns: $campaignsOfTheShop); @endphp
            <li>
                <a href="{{ route('admin.commerce.campaigns.index', ['market' => $shop]) }}">
                    @include('admin-views.commerce.partials._front', ['seen' => CampaignCalendar::seenNow(campaigns: $campaignsOfTheShop)])
                    <b><x-k.flag :market="$shop" :size="18" />{{ StorefrontChoice::nameOf($shop) }}</b>
                    <small>{{ translate('running_now') }}: <span class="k-num">{{ $counted[CampaignCalendar::LIVE] }}</span></small>
                </a>
            </li>
        @endforeach
    </ul>
</section>
