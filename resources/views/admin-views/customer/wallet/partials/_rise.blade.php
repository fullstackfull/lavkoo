{{-- How a bonus grows with the money that is put in, as stacks of coins on a counter: none before the least amount, then every stack higher than the one before it, then all
     alike. Expects `starts` from 0 to 1, how high the first stack is beside the last, and `stacks`, how many are drawn; the words under them are its slot. --}}
<div class="k-rise" style="--k-starts: {{ round($starts, 3) }}" data-k-rise>
    <span class="k-rise__coins" aria-hidden="true">
        @for ($stack = 0; $stack < $stacks; $stack++)
            @php $at = (($stack + .5) / $stacks - .2) / .46; @endphp
            <i @class(['is-nothing' => $at < 0]) style="--k-i: {{ $stack }}; --k-at: {{ round(max(0, min(1, $at)), 3) }}"></i>
        @endfor
    </span>
    {{ $slot ?? '' }}
</div>
