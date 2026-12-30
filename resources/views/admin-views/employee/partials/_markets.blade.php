{{-- The markets somebody works in, null for all of them. Expects `markets`; `named` writes the names out however many there are. In a shop of one country
     everybody works in it, so nothing is said. --}}
@php
    use App\Services\Storefront\StorefrontChoice;
    use App\Services\Storefront\StorefrontResolver;
@endphp
@if ($markets !== null || StorefrontResolver::fromConfig()->isEnabled())
    <span class="k-worksin">
        @if ($markets === null)
            <x-k.icon name="globe" :size="16" /><span>{{ translate('every_market') }}</span>
        @elseif ($markets === [])
            <span class="is-none">{{ translate('no_market_any_more') }}</span>
        @else
            @foreach ($markets as $market)
                <span data-k-tip="{{ StorefrontChoice::nameOf(country: $market) }}"><x-k.flag :market="$market" :size="18" />@if (count($markets) === 1 || !empty($named))<bdi>{{ StorefrontChoice::nameOf(country: $market) }}</bdi>@endif</span>
            @endforeach
        @endif
    </span>
@endif
