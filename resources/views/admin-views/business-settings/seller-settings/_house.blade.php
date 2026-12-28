{{-- The house of the shops: every right a shop can have is a window of it, and a window is lit while the right is given. --}}
@php
    $sellerPos = getWebConfig('seller_pos');
    $vendorRegistration = getWebConfig('seller_registration');
    $minimumOrderAmountBySeller = getWebConfig('minimum_order_amount_by_seller');
    $vendorReviewReplyStatus = getWebConfig('vendor_review_reply_status') ?? 0;
    $vendorCanEditOrderStatus = getWebConfig('vendor_can_edit_order') ?? 0;
    $activeAuctionForVendor = getWebConfig('active_auction_for_vendor') ?? 0;
@endphp
<section class="k-house" data-k-part="{{ translate('what_a_shop_may_do') }}" aria-labelledby="what-a-shop-may-do">
    <header class="k-house__sign">
        <h2 id="what-a-shop-may-do">{{ translate('what_a_shop_may_do') }}</h2>
        <p>{{ translate('a_window_is_lit_while_the_shops_have_this_right') }}</p>
    </header>
    <div class="k-pane-of-house form-group">
        <span class="k-pane-of-house__arch" data-k-follows="seller_pos" aria-hidden="true"><x-k.scene name="receipt" :height="104" /></span>
        <div class="k-pane-of-house__sill">
            <label class="k-line__name" for="vendor-pos">{{ translate('active_Pos_For_Vendor') }}</label>
            <label class="switcher" for="vendor-pos">
                <input class="switcher_input" type="checkbox" value="1" name="seller_pos" id="vendor-pos" {{ $sellerPos == 1 ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/pos-seller-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/pos-seller-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_POS_for_Vendor') }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_POS_for_Vendor') }}"
                       data-on-message="<p>{{ translate('if_enabled_POS_option_will_be_available_on_the_vendor_panel_and_vendor_app') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_POS_option_will_be_hidden_from_the_Vendor_Panel_and_vendor_app') }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
            <p>{{ translate('if_enabled_pos_will_be_available_on_the_vendor_panel') }}</p>
        </div>
    </div>
    <div class="k-pane-of-house form-group">
        <span class="k-pane-of-house__arch" data-k-follows="minimum_order_amount_by_seller" aria-hidden="true"><x-k.scene name="bag_full" :height="104" /></span>
        <div class="k-pane-of-house__sill">
            <label class="k-line__name" for="minimum-order-amount-by-vendor">{{ translate('minimum_order_amount') }}</label>
            <label class="switcher" for="minimum-order-amount-by-vendor">
                <input class="switcher_input" type="checkbox" value="1" name="minimum_order_amount_by_seller" id="minimum-order-amount-by-vendor" {{ $minimumOrderAmountBySeller == 1 ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/minimum-order-amount-feature-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/minimum-order-amount-feature-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_the_Set_Minimum_Order_Amount_option') . '?' }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_the_Set_Minimum_Order_Amount_option') . '?' }}"
                       data-on-message="<p>{{ translate('if_enabled_Vendors_can_set_minimum_order_amount_for_their_stores_by_themselves') . '.' }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_Vendors_cannot_set_the_minimum_order_amount_for_their_store_and_the_admin_will_set_it') . '.' }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
            <p>{{ translate('if_enabled_vendors_can_set_minimum_order_amount_for_their_orders') }}</p>
        </div>
    </div>
    <div class="k-pane-of-house k-pane-of-house--door form-group">
        <span class="k-pane-of-house__arch" data-k-follows="seller_registration" aria-hidden="true"><x-k.scene name="door" :height="172" /></span>
        <div class="k-pane-of-house__sill">
            <label class="k-line__name" for="vendor-registration">{{ translate('enable_vendor_registration') }}</label>
            <label class="switcher" for="vendor-registration">
                <input class="switcher_input" type="checkbox" value="1" name="seller_registration" id="vendor-registration" {{ $vendorRegistration == 1 ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-modal-form="#update-vendor-settings-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/self-registrations-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/self-registrations-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_Self_Registration') . '?' }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_Self_Registration') . '?' }}"
                       data-on-message="<p>{{ translate('Enabling_this_option_allows_vendors_to_send_requests_to_become_registered') }}</p>"
                       data-off-message="<p>{{ translate('Disabling_this_option_will_not_allow_vendors_to_send_requests_to_become_registered.') }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
            <p>{{ translate('enabling_this_option_allows_users_to_send_requests_to_become_registered') }}</p>
        </div>
    </div>
    <div class="k-pane-of-house form-group">
        <span class="k-pane-of-house__arch" data-k-follows="vendor_review_reply_status" aria-hidden="true"><x-k.scene name="chat" :height="104" /></span>
        <div class="k-pane-of-house__sill">
            <label class="k-line__name" for="vendor-review-reply-status">{{ translate('vendor_can_reply_on_review') }}</label>
            <label class="switcher" for="vendor-review-reply-status">
                <input class="switcher_input" type="checkbox" value="1" name="vendor_review_reply_status" id="vendor-review-reply-status" {{ $vendorReviewReplyStatus == 1 ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/vendor-review-reply-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/vendor-review-reply-off.png') }}"
                       data-on-title="{{ translate('By_Turning_On_Vendor_Review_Reply_Option') . '?' }}"
                       data-off-title="{{ translate('By_Turning_Off_Vendor_Review_Reply_Option') . '?' }}"
                       data-on-message="<p>{{ translate('If_you_turn_on_this_seller_will_be_able_to_reply_of_review') . '.' }}</p>"
                       data-off-message="<p>{{ translate('If_you_turn_off_this_seller_will_not_be_able_to_reply_of_review') . '.' }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
            <p>{{ translate('enable_this_option_to_allow_vendors_to_reply_to_customer_reviews') }}</p>
        </div>
    </div>
    <div class="k-pane-of-house form-group">
        <span class="k-pane-of-house__arch" data-k-follows="vendor_can_edit_order" aria-hidden="true"><x-k.scene name="parcel_open" :height="104" /></span>
        <div class="k-pane-of-house__sill">
            <label class="k-line__name" for="vendor-can-edit-order">{{ translate('Vendor_can_edit_order') }}</label>
            <label class="switcher" for="vendor-can-edit-order">
                <input class="switcher_input" type="checkbox" value="1" name="vendor_can_edit_order" id="vendor-can-edit-order" {{ $vendorCanEditOrderStatus == 1 ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/vendor-review-reply-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/vendor-review-reply-off.png') }}"
                       data-on-title="{{ translate('By_Turning_On_Vendor_Edit_Order_Option') . '?' }}"
                       data-off-title="{{ translate('By_Turning_Off_Vendor_Edit_Order_Option') . '?' }}"
                       data-on-message="<p>{{ translate('If_you_turn_on_this_vendor_will_be_able_to_edit_his_orders') . '.' }}</p>"
                       data-off-message="<p>{{ translate('If_you_turn_off_this_vendor_will_not_be_able_to_edit_his_orders') . '.' }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
            <p>{{ translate('enable_this_option_to_allow_vendors_can_be_edit_order') }}</p>
        </div>
    </div>
    @if (function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction'))
        <div class="k-house__board form-group">
            <label class="k-line__name" for="active-auction-for-vendor">{{ translate('active_auction_for_vendor') }}</label>
            <label class="switcher" for="active-auction-for-vendor"
                   @if (getWebConfig(name: 'auction_feature_status') != 1) data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="{{ translate('Please enable the auction feature first to allow vendors to create auctions.') }}" @endif>
                <input class="switcher_input" type="checkbox" value="1" name="active_auction_for_vendor" id="active-auction-for-vendor"
                       {{ getWebConfig(name: 'auction_feature_status') == 1 && $activeAuctionForVendor == 1 ? 'checked' : '' }}
                       @if (getWebConfig(name: 'auction_feature_status') != 1) disabled @endif
                       data-modal-type="input-change"
                       data-on-title="{{ translate('want_to_Turn_ON_Auction_for_Vendor') . '?' }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_Auction_for_Vendor') . '?' }}"
                       data-on-message="<p>{{ translate('if_enabled_vendors_will_be_able_to_create_auctions') . '.' }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_vendors_will_not_be_able_to_create_new_auctions') . '.' }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
            <p>{{ translate('enable_to_allow_vendors_to_create_auctions.') }} {{ translate('once_this_feature_is_turned_off,_vendors_cannot_create_new_auctions.') }}</p>
        </div>
    @endif
</section>
