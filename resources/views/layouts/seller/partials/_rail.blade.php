{{-- Clicking a rail group navigates to its first panel item and switches the panel. It never
     opens a flyout on desktop (handoff 02 §2). --}}
<nav class="sc-rail" aria-label="{{ translate('sections') }}">
    <a class="sc-rail__mark" href="{{ route('seller.home') }}" aria-label="{{ translate('nav_home') }}">
        <img src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-ivory.svg') }}" alt="" width="44" height="24">
    </a>
    @foreach ($scNav as $group)
        <a class="sc-rail__item{{ $scActive['group'] === $group['key'] ? ' is-active' : '' }}"
           href="{{ $group['items'][0]['href'] ?? '#' }}"
           title="{{ translate($group['label']) }}"
           @if ($scActive['group'] === $group['key']) aria-current="page" @endif>
            <x-sc.icon :name="$group['icon']" :size="18" />
            <span class="sc-rail__label">{{ translate($group['label']) }}</span>
            @if (!empty($group['alert']))<span class="sc-rail__dot sc-rail__dot--{{ $group['alert'] }}"></span>@endif
        </a>
    @endforeach
</nav>
