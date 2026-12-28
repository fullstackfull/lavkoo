{{-- The seal of a brand: wax once it is given, a dotted place while it is asked for, broken when it was refused or taken back. --}}
@php
    $isWhole = $state === 'approved';
    $isBroken = in_array($state, ['rejected', 'revoked', 'expired'], true);
@endphp
<span class="k-seal {{ $isWhole ? 'is-given' : ($isBroken ? 'is-broken' : 'is-asked') }}" aria-hidden="true">
    <svg viewBox="0 0 120 120" focusable="false">
        <path class="k-seal__wax" d="M60 5c9 0 13 6 22 9s17 2 22 10 0 15 4 23 9 12 6 22-11 11-16 19-5 17-14 21-15-1-24 1-15 8-24 3-8-13-15-20S6 82 5 73s7-13 9-22-1-18 6-25 15-5 22-10S52 5 60 5Z" />
        <circle class="k-seal__rim" cx="60" cy="60" r="38" />
        @if ($isBroken)<path class="k-seal__crack" d="M70 2 58 30l12 14-20 22 13 14-15 38" />@endif
    </svg>
    @if ($brand?->image)
        <img src="{{ getStorageImages(path: $brand->image_full_url, type: 'backend-brand') }}" alt="" width="66" height="66" loading="lazy">
    @else
        <b>{{ mb_substr($brand?->name ?? '?', 0, 1) }}</b>
    @endif
</span>
