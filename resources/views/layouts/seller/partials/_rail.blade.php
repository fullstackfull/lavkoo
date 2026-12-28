@php
    $railIcons = ['home' => 'home', 'orders' => 'orders', 'catalog' => 'catalog', 'inventory' => 'layers', 'pricing' => 'tag', 'fulfilment' => 'truck', 'finance' => 'bank',
        'operations' => 'pulse', 'growth' => 'trend-up', 'trust' => 'shield-check', 'platform' => 'plug', 'organization' => 'customers'];
@endphp
{{-- A section leads to the first of its pages and opens the list of them; ⌘1 to ⌘9 do the same from the keyboard. --}}
<nav class="v2-rail" aria-label="{{ translate('sections') }}">
    <a class="v2-rail-mark" href="{{ route('seller.home') }}" aria-label="{{ translate('nav_home') }}">
        <img class="k-by-day" src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" alt="" width="46" height="25">
        <img class="k-by-night" src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-ivory.svg') }}" alt="" width="46" height="25">
    </a>
    <div class="v2-rail-items">
        @foreach ($scNav as $group)
            <a class="v2-rail-btn {{ $scActive['group'] === $group['key'] ? 'v2-is-active' : '' }}" href="{{ $group['items'][0]['href'] ?? '#' }}"
               data-section="{{ $group['key'] }}" data-label="{{ translate($group['label']) }}">
                <x-k.icon :name="$railIcons[$group['key']] ?? 'grid'" :size="20" />
                @if (!empty($group['alert']))<i class="k-rail-waits is-{{ $group['alert'] }}" aria-hidden="true"></i>@endif
                <span class="v2-rail-label">{{ translate($group['label']) }}</span>
            </a>
        @endforeach
    </div>
</nav>
