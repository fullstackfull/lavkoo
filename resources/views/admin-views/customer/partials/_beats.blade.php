{{-- The orders of one customer on a line of the last half year that ends today: a dot where each was placed, hollow where it came to nothing. Expects `bought`, a WhatACustomerBought. --}}
@if ($bought->beats)
    <span class="k-beats" aria-hidden="true">@foreach (array_slice($bought->beats, 0, 40) as $beat)<i @class(['is-left' => $beat['left']]) style="--k-at:{{ $beat['at'] }}"></i>@endforeach</span>
@else
    <span class="k-beats is-still" aria-hidden="true"></span>
@endif
