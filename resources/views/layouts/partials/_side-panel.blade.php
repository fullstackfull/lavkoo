{{-- The panel beside a list. A row that names what it is about in `data-k-side` is read here; side.js asks for it and stands the panel beside the list, or over the page where there is no room for both. --}}
<div class="k-side__shade" data-k-side-close></div>
<aside class="k-side" id="k-side" aria-labelledby="k-side-title" tabindex="-1" hidden>
    <div class="k-side__grip">
        <button type="button" data-k-side-step="-1" aria-label="{{ translate('previous') }}"><x-k.icon name="chevron-up" :size="17" /></button>
        <button type="button" data-k-side-step="1" aria-label="{{ translate('next') }}"><x-k.icon name="chevron-down" :size="17" /></button>
    </div>
    <div class="k-side__sheet">
        <header class="k-side__head">
            <h2 class="k-side__title" id="k-side-title"></h2>
            <a class="k-round k-round--small" data-k-side-page href="#" aria-label="{{ translate('open_full_page') }}" title="{{ translate('open_full_page') }}"><x-k.icon name="arrow-out" :size="17" /></a>
            <button type="button" class="k-round k-round--small" data-k-side-close aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="17" /></button>
        </header>
        <div class="k-side__body" tabindex="0" role="region" aria-labelledby="k-side-title" aria-live="polite"></div>
    </div>
</aside>
