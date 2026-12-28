{{-- The envelope a letter came in: closed until it is read, then open with the paper in it. Expects `isSeen`. --}}
<svg class="k-envelope {{ $isSeen ? 'is-open' : '' }}" viewBox="0 -3 56 51" width="56" height="51" aria-hidden="true" focusable="false">
    <rect class="k-envelope__back" x="3" y="15" width="50" height="31" rx="5" />
    @if ($isSeen)<path class="k-envelope__flap" d="M4 17 26 .8a3.4 3.4 0 0 1 4 0L52 17Z" />@endif
    <g class="k-envelope__paper"><rect x="10" y="7" width="36" height="30" rx="2.5" /><path d="M16 14h17M16 19.500h24" /></g>
    <path class="k-envelope__front" d="M3 18.500 25 34a5 5 0 0 0 6 0l22-15.500V41a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5Z" />
    @unless ($isSeen)
        <path class="k-envelope__flap" d="M3.200 18.500A5 5 0 0 1 8 15h40a5 5 0 0 1 4.800 3.500L31 34a5 5 0 0 1-6 0Z" />
        <circle class="k-envelope__seal" cx="28" cy="32" r="5" />
    @endunless
</svg>
