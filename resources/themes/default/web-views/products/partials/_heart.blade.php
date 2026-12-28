<button type="button" class="lk-btn is-round lk-heart product-action-add-wishlist" data-product-id="{{ $product['id'] }}" aria-pressed="{{ $isKept ? 'true' : 'false' }}" aria-label="{{ translate('add_to_wishlist') }}">
    <i class="fa {{ $isKept ? 'fa-heart' : 'fa-heart-o' }} wishlist_icon_{{ $product['id'] }}" aria-hidden="true"></i>
    <span class="wishlist-tooltip" role="status"><span class="add">{{ translate('added_to_wishlist') }}</span><span class="remove">{{ translate('removed_from_wishlist') }}</span></span>
</button>
