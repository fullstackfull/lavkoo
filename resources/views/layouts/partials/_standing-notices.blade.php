{{-- What waits for somebody and stops nobody: goods that run low, and goods customers asked for. It shows itself once, then waits behind this button. The scripts of the panel fill the notices and make them active. --}}
<div class="v2-dropdown k-standing" data-k-standing hidden>
    <button class="v2-icon-btn" type="button" data-v2-dropdown-toggle data-v2-tooltip="{{ translate('stock_notices') }}" aria-label="{{ translate('stock_notices') }}">
        <x-k.icon name="bottle" :size="20" />
        <span class="k-standing__mark" aria-hidden="true"></span>
    </button>
    <div class="v2-dropdown-menu k-standing__menu">
        <div class="k-standing__notice product-limited-stock-alert">
            <img class="image" src="" alt="">
            <div class="k-standing__said">
                <h3 class="title"></h3>
                <p class="message"></p>
                <div class="k-standing__ways">
                    <a href="javascript:" class="k-btn k-btn--primary k-btn--sm product-list">{{ translate('click_to_view') }}</a>
                    <a href="javascript:" class="product-stock-alert-hide">{{ translate('do_not_show_again') }}</a>
                </div>
            </div>
            <button type="button" class="k-round k-round--small product-stock-limit-close" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="k-standing__notice product-restock-stock-alert">
            <img class="image" src="" alt="">
            <div class="k-standing__said">
                <h3 class="title"></h3>
                <p class="message"></p>
                <div class="k-standing__ways">
                    <a href="javascript:" class="k-btn k-btn--primary k-btn--sm get-view-by-onclick product-link" data-link="">{{ translate('click_to_view') }}</a>
                    <a href="javascript:" class="product-restock-request-alert-hide">{{ translate('do_not_show_again') }}</a>
                </div>
            </div>
            <button type="button" class="k-round k-round--small product-restock-stock-close" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
    </div>
</div>
