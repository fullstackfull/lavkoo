@props(['of'])
{{-- The parts of a long form, to jump between. panels.js writes them from the headings the form already has. --}}
<nav {{ $attributes->merge(['class' => 'k-contents']) }} data-k-contents="{{ $of }}" aria-label="{{ translate('on_this_page') }}" hidden>
    <span class="k-contents__title">{{ translate('on_this_page') }}</span>
    <ol class="k-contents__list"></ol>
</nav>
