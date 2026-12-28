{{-- How a bonus grows with the money that is put in: nothing before the least amount, then a slope, then level. Expects `starts` from 0 to 1; the words under it are its slot. --}}
<div class="k-rise" style="--k-starts: {{ round($starts, 3) }}" data-k-rise>
    <i class="k-rise__sand" aria-hidden="true"></i>
    <i class="k-rise__money" aria-hidden="true"></i>
    {{ $slot ?? '' }}
</div>
