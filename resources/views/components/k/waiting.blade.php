@props(['label' => null])
{{-- The two rings of the name run through each other while something is being fetched. --}}
<span {{ $attributes->merge(['class' => 'k-wait']) }} role="status">
    <svg class="k-rings" viewBox="0 0 96 48" aria-hidden="true">
        <path class="k-rings__base" d="M48 24C39 9 33 5 25 5a19 19 0 1 0 0 38c8 0 14-4 23-19S63 5 71 5a19 19 0 1 1 0 38c-8 0-14-4-23-19Z"/>
        <path class="k-rings__run" pathLength="100" d="M48 24C39 9 33 5 25 5a19 19 0 1 0 0 38c8 0 14-4 23-19S63 5 71 5a19 19 0 1 1 0 38c-8 0-14-4-23-19Z"/>
    </svg>
    <span class="visually-hidden">{{ $label ?? translate('Loading') }}</span>
</span>
