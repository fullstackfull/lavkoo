{{-- A product in a line: its picture in the niche, its name, and the market it belongs to. $one is what GoodsByNumber told, or null where the product is gone. --}}
<span class="k-ware">
    @if ($one)
        <img src="{{ $one['picture'] }}" alt="" loading="lazy" width="44" height="52">
        <span><b><bdi>{{ $one['name'] }}</bdi></b><small>@if ($one['market']){{ $one['market'] }}@else{{ $one['code'] }}@endif @isset($beside) · {{ $beside }}@endisset</small></span>
    @else
        <i aria-hidden="true"><x-k.icon name="catalog" :size="18" /></i>
        <span><b><bdi>{{ $called ?? translate('product_no_longer_available') }}</bdi></b><small>@isset($number)#{{ $number }}@endisset @isset($beside) · {{ $beside }}@endisset</small></span>
    @endif
</span>
