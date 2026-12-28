{{-- Whether the home page shows the category ($of: home_status), or its auctions (auction_home_status). It asks before it changes, and changes without a reload. --}}
@php
    $isAuction = $of === 'auction_home_status';
    $id = ($isAuction ? 'category-auction-status' : 'category-status') . $category['id'];
    $about = $category['defaultname'] . ($isAuction ? ' ' . translate('Auction') : '');
@endphp
<form action="{{ route('admin.category.status') }}" method="post" id="{{ $id }}-form" class="no-reload-form k-bay__switch">
    @csrf
    <input type="hidden" name="status_type" value="{{ $of }}">
    <input type="hidden" name="id" value="{{ $category['id'] }}">
    <label class="switcher" for="{{ $id }}" data-k-tip="{{ $word }}">
        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="{{ $of }}" id="{{ $id }}" {{ $category[$of] == 1 ? 'checked' : '' }}
               aria-label="{{ $word }}: {{ $category['defaultname'] }}"
               data-modal-type="input-change-form" data-modal-form="#{{ $id }}-form"
               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-on.png') }}"
               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-off.png') }}"
               data-on-title="{{ translate('show_on_the_home_page') }}: {{ $about }}"
               data-off-title="{{ translate('take_off_the_home_page') }}: {{ $about }}"
               data-on-message="<p>{{ translate($isAuction ? 'This_category_will_be_visible_in_the_auction_category_wise_section_on_the_website.' : 'if_enabled_this_category_it_will_be_visible_from_the_category_wise_product_section_in_the_website_and_customer_app_in_the_homepage') }}</p>"
               data-off-message="<p>{{ translate($isAuction ? 'This_category_will_be_hidden_from_the_auction_category_wise_section_on_the_website.' : 'if_disabled_this_category_it_will_be_hidden_from_the_category_wise_product_section_in_the_website_and_customer_app_in_the_homepage') }}</p>"
               data-on-button-text="{{ translate('turn_on') }}" data-off-button-text="{{ translate('turn_off') }}">
        <span class="switcher_control"></span>
    </label>
    @if ($isAuction)<span>{{ $word }}</span>@endif
</form>
