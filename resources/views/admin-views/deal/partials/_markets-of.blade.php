{{-- The markets a deal runs in, by flag and name; more than three stand together as flags. Nothing while storefronts are off. Pass $promotionMarkets and $promotion. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $markets = $promotionMarkets->applies() ? $promotionMarkets->of($promotion) : null;
@endphp
@if ($markets === [])
    <span class="k-lands" data-markets="{{ implode(', ', $markets) ?: translate('every_market') }}">{{ translate('every_market') }}</span>
@elseif ($markets)
    <span class="k-lands" data-markets="{{ implode(', ', $markets) ?: translate('every_market') }}">
        @foreach ($markets as $market)
            <span @if (count($markets) > 2) title="{{ StorefrontChoice::nameOf($market) }}" @endif><x-k.flag :market="$market" :size="16" />@if (count($markets) > 2)<span class="visually-hidden">{{ StorefrontChoice::nameOf($market) }}</span>@else{{ StorefrontChoice::nameOf($market) }}@endif</span>
        @endforeach
    </span>
@endif
