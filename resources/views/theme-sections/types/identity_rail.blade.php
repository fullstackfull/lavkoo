{{-- The people and shops with a public page. Each card is the design the section asks for, or the one the settings of the profiles give. --}}
@php
    $isRail = ($s['style'] ?? 'rail') === 'rail';
    $isMosaic = ($s['style'] ?? 'rail') === 'mosaic' && $people['lists']->isEmpty();
    $railId = 'ml-people-' . ($__section['id'] ?? $loop->index);
    $look = $people['look'];
@endphp
<x-lk.area name="people" later />
@include('theme-sections.partials.heading', ['head' => ['title' => $people['lists']->isEmpty() ? translate('people_and_shops') : translate('lists_of_products'), 'way' => ($s['view_all'] ?? true) ? $people['way'] : null, 'row' => $isRail ? $railId : null]])
<div @class(['ml-rail lk-people__rail' => $isRail, 'lk-people__cols' => !$isRail && !$isMosaic, 'lk-people__mosaic' => $isMosaic, 'is-' . $look['card'] => $people['lists']->isEmpty()]) id="{{ $railId }}">
    @foreach ($people['cards'] as $card)
        @include('web-views.profiles._card')
    @endforeach
    @foreach ($people['lists'] as $one)
        @include('web-views.profiles._list-card')
    @endforeach
</div>
