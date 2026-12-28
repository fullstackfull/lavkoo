@props(['label' => null])
{{-- The pages that belong together, one <x-k.way-to> each. The page that is open is lit and stands in the middle; when they do not fit, the round button lists them all. --}}
<nav {{ $attributes->merge(['class' => 'k-way']) }} data-k-way aria-label="{{ $label ?? translate('pages_of_this_section') }}">
    <div class="k-segments k-way__strip" data-k-segments>{{ $slot }}</div>
    <details class="k-way__all">
        <summary class="k-round" aria-label="{{ translate('all_pages_of_this_section') }}"><x-k.icon name="grid" /></summary>
        <div class="k-way__list"></div>
    </details>
</nav>
