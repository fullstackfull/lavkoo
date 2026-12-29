{{-- A new order has come in while the panel was open: custom.js opens this and gives its two keys their work. --}}
<div class="modal k-dialog k-dialog--narrow" id="popup-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="popup-modal-name">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content k-arrived">
            <x-k.scene name="parcel" :height="116" />
            <h2 id="popup-modal-name">{{ translate('you_have_new_order') }}</h2>
            <div class="k-arrived__ways">
                <button type="button" class="k-btn k-btn--primary check-order">{{ translate('let_me_check') }}</button>
                <button type="button" class="k-btn k-btn--ghost ignore-check-order">{{ translate('Ignore_this_now') }}</button>
            </div>
        </div>
    </div>
</div>

{{-- The one search of the panel: the pages of the menu answer while one types, everything else as soon as the server has found it. Opened by its place in the head and by ⌘K. --}}
<div class="modal fade k-ask" id="advanceSearchModal" tabindex="-1" aria-label="{{ translate('Search') }}" aria-hidden="true">
    <div class="modal-dialog advanced-search-modal-dialog">
        <div class="modal-content">
            <form class="k-ask__line" id="searchForm" action="javascript:" role="search">
                @csrf
                <x-k.icon name="search" :size="22" />
                <input autocomplete="off" class="search-input" id="advance-search-input-global" maxlength="255" name="search" type="search"
                       placeholder="{{ translate('search_for_a_page_an_order_a_product_or_a_customer') }}" aria-label="{{ translate('Search') }}" autofocus>
                <button type="button" class="k-round k-round--small" data-bs-dismiss="modal" aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="16" /></button>
            </form>
            <div class="k-ask__pages" id="k-ask-pages" hidden></div>
            <div class="k-ask__found search-result" id="searchResults">
                <div id="searchLoaderOverlay" class="k-ask__runs d-none"><i aria-hidden="true"></i><span role="status">{{ translate('searching_everywhere_in_the_panel') }}</span></div>
                <p class="k-ask__quiet">{{ translate('write_a_name_or_a_number_and_the_places_where_it_stands_appear_here') }}</p>
            </div>
            <p class="k-ask__keys" aria-hidden="true">
                <span><kbd>↑</kbd><kbd>↓</kbd> {{ translate('navigate') }}</span>
                <span><kbd>↵</kbd> {{ translate('open') }}</span>
                <span><kbd>esc</kbd> {{ translate('close') }}</span>
            </p>
        </div>
    </div>
</div>
