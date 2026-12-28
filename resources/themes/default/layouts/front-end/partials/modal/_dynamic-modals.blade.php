{{-- The four questions and answers any page may give. One drawing, one sentence, what one can do. --}}
<div class="modal fade lk-ask" id="out-of-stock-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="out-of-stock-modal-title">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            <x-lk.scene name="shelf" :height="120" />
            <h2 class="lk-ask__title" id="out-of-stock-modal-message">{{ translate('Out_of_stock') }}</h2>
            <div class="lk-ask__do">
                <button type="button" class="lk-btn is-main" data-dismiss="modal">{{ translate('Okay') }}</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade lk-ask" id="add-wishlist-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="add-wishlist-modal-title">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            <x-lk.scene name="heart" :height="120" />
            <h2 class="lk-ask__title" id="add-wishlist-modal-title">{{ translate('Product_added_to_wishlist') }}</h2>
            <div class="lk-ask__do">
                <button type="button" class="lk-btn is-main" data-dismiss="modal">{{ translate('Okay') }}</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade lk-ask" id="login-alert-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="login-alert-modal-title">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            <x-lk.scene name="door" :height="120" />
            <h2 class="lk-ask__title" id="login-alert-modal-title">{{ translate('Please_Sign_in') }}</h2>
            <p>{{ translate('You_need_to_Sign_in_to_view_this_feature') }}</p>
            <div class="lk-ask__do">
                <button type="button" class="lk-btn is-quiet" data-dismiss="modal">{{ translate('Cancel') }}</button>
                <a href="{{ route('customer.auth.login') }}" class="lk-btn is-main">{{ translate('sign_in') }}</a>
            </div>
        </div>
    </div>
</div>

<div class="modal fade lk-ask" id="remove-address" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="remove-address-title">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            <x-lk.scene name="pin" :height="120" />
            <h2 class="lk-ask__title" id="remove-address-title">{{ translate('shall_this_address_go') }}</h2>
            <p>{{ translate('This_address_will_be_removed_from_this_list') }}</p>
            <div class="lk-ask__do">
                <button type="button" class="lk-btn is-quiet" data-dismiss="modal">{{ translate('Cancel') }}</button>
                <a href="javascript:" class="lk-btn is-back" id="remove-address-link" data-by-post>{{ translate('Remove') }}</a>
            </div>
        </div>
    </div>
</div>
