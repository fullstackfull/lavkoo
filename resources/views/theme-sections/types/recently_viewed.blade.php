{{-- What this visitor looked at, shown back to them, read from their own first-party cookie and nobody else's. --}}
@php
    $seenRail = ($s['style'] ?? 'rail') !== 'grid';
    $seenRailId = 'ml-seen-' . ($__section['id'] ?? $loop->index);
@endphp
@include('theme-sections.partials.heading', ['head' => ['title' => translate('Recently_Viewed'), 'row' => $seenRail ? $seenRailId : null]])
@include('theme-sections.partials.shelf', ['rail' => $seenRail, 'id' => $seenRailId, 'products' => $seenProducts])
