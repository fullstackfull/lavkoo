{{-- The people and shops with a public page. Each card is the design the section asks for, or the one the settings of the profiles give. --}}
@php
    $isRail = ($s['style'] ?? 'rail') === 'rail';
    $railId = 'ml-people-' . ($__section['id'] ?? $loop->index);
    $look = $people['look'];
@endphp
<x-lk.area name="people" later />
@include('theme-sections.partials.heading', ['head' => ['title' => translate('people_and_shops'), 'way' => ($s['view_all'] ?? true) ? $people['way'] : null, 'row' => $isRail ? $railId : null]])
<div @class(['ml-rail lk-people__rail' => $isRail, 'lk-people__cols' => !$isRail, 'is-' . $look['card']]) id="{{ $railId }}">
    @foreach ($people['cards'] as $card)
        @include('web-views.profiles._card')
    @endforeach
</div>
