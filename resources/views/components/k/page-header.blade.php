@props([
    'title',
    'subtitle' => null,
    'back' => null,         // the address of the page this one belongs to
    'backLabel' => null,    // and its name
])
<header {{ $attributes->merge(['class' => 'k-page-head']) }}>
    <div @class(['k-page-head__said' => $back])>
        @if ($back)<a class="k-round k-page-head__back" href="{{ $back }}" aria-label="{{ $backLabel ?? translate('back') }}" data-k-tip="{{ $backLabel ?? translate('back') }}"><x-k.icon name="chevron-start" :directional="true" /></a>@endif
        <h1 class="k-page-head__title">{{ $title }}</h1>
        @if ($subtitle)<p class="k-page-head__sub">{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)<div class="k-page-head__actions">{{ $actions }}</div>@endisset
</header>
