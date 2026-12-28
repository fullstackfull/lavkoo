{{-- The home page of one shop, small: what a campaign hangs in it now, and between that the page's own shelves. Pass $seen of CampaignCalendar::seenNow(). --}}
@php use App\Services\Commerce\CampaignRules; @endphp
<span class="k-front" aria-hidden="true">
    <span class="k-front__bar"><i></i><i></i><i></i></span>
    @foreach (CampaignRules::SLOTS as $slot)
        <span class="k-front__place is-{{ $slot }} {{ isset($seen[$slot]) ? 'is-dressed' : '' }}">@isset($seen[$slot])@include('admin-views.commerce.partials._what-hangs', ['section' => $seen[$slot]['section']])@endisset</span>
        @if (!$loop->last)<span class="k-front__shelf"><i></i><i></i><i></i><i></i></span>@endif
    @endforeach
</span>
