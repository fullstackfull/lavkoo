{{-- One market as a purse: what a customer can pay with stands in it, what is missing is only its outline. --}}
@php
    use App\Services\Payments\WaysToPayInEachMarket as Ways;

    $stateOf = static fn (string $way): string => 'is-' . $market['ways'][$way];
@endphp
<svg class="k-purse__drawing" viewBox="0 0 160 128" aria-hidden="true" focusable="false">
    <path class="k-purse__back" d="M14 58c0-7 5-11 12-11h108c7 0 12 4 12 11v14H14z" />
    <g class="k-purse__thing {{ $stateOf(Ways::TRANSFER) }}" data-way="{{ Ways::TRANSFER }}" style="--k-place: 2"><g transform="rotate(8 112 40)"><path class="k-purse__paper" d="M95 10h26l9 9v62H95z" /><path class="k-purse__ink" d="M101 24h20M101 31h22M101 38h14" /></g></g>
    <g class="k-purse__thing {{ $stateOf(Ways::CASH) }}" data-way="{{ Ways::CASH }}" style="--k-place: 0"><g transform="rotate(-13 44 46)"><rect class="k-purse__note" x="14" y="22" width="64" height="54" rx="5" /><circle class="k-purse__ink" cx="46" cy="40" r="8" /><path class="k-purse__ink" d="M21 29h5M66 29h5" /></g></g>
    <g class="k-purse__thing {{ $stateOf(Ways::CARD) }}" data-way="{{ Ways::CARD }}" style="--k-place: 1"><g transform="rotate(-3 78 34)"><rect class="k-purse__card" x="48" y="12" width="62" height="70" rx="7" /><path class="k-purse__stripe" d="M48 24h62" /><rect class="k-purse__chip" x="55" y="33" width="12" height="9" rx="2.5" /></g></g>
    <g class="k-purse__thing {{ $stateOf(Ways::WALLET) }}" data-way="{{ Ways::WALLET }}" style="--k-place: 3"><circle class="k-purse__coin" cx="130" cy="50" r="15" /><circle class="k-purse__ink" cx="130" cy="50" r="10" /></g>
    <path class="k-purse__front" d="M14 58c4 6 8 8 16 8h26c7 0 9 7 24 7s17-7 24-7h26c8 0 12-2 16-8v44c0 13-9 22-22 22H36c-13 0-22-9-22-22z" />
    <path class="k-purse__stitch" d="M21 70c3 2 6 2.500 10 2.500h23c6 0 9 7 26 7s20-7 26-7h23c4 0 7-.5 10-2.500v31c0 10-7 17-17 17H38c-10 0-17-7-17-17z" />
</svg>
