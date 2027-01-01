{{-- The rooms of an account in four groups: beside every room on a wide screen, and a page of their own on a phone (`$roomy`). A figure stands only where something was counted. --}}
@php
    $roomy ??= false;
    $holds = app(\App\Services\Storefront\AccountAtAGlance::class)->of(customer: auth('customer')->user());
    $inbox = getWebConfig(name: 'business_mode') == 'multi' ? 'vendor' : 'delivery-man';
@endphp
<nav @class(['lk-rooms', 'is-roomy' => $roomy]) aria-label="{{ translate('account') }}">
    <div @class(['lk-rooms__group', 'lk-pane' => $roomy])>
        <h2><span>{{ translate('what_i_buy') }}</span>@if ($roomy)<x-lk.scene name="parcel" :height="76" />@endif</h2>
        <a href="{{ route('account-oder') }}" @if (Request::is('account-oder*') || Request::is('account-order-details*')) aria-current="page" @endif><x-lk.icon name="orders" /><span>{{ translate('my_orders') }}</span>@if ($holds['orders'])<b>{{ $holds['orders'] }}</b>@endif</a>
        <a href="{{ route('track-order.index') }}" @if (Request::is('track-order*')) aria-current="page" @endif><x-lk.icon name="route" /><span>{{ translate('track_order') }}</span></a>
        <a href="{{ route('wishlists') }}" @if (Request::is('wishlists*')) aria-current="page" @endif><x-lk.icon name="heart" /><span>{{ translate('wishlist') }}</span></a>
        @if (app(\App\Services\Storefront\ComparedProducts::class)->isOn())
            <a href="{{ route('product-compare.index') }}" @if (Request::is('product-compare/*')) aria-current="page" @endif><x-lk.icon name="layers" /><span>{{ translate('products_side_by_side') }}</span></a>
        @endif
        <a href="{{ route('user-restock-requests') }}" @if (Request::is('user-restock-requests')) aria-current="page" @endif><x-lk.icon name="bell" /><span>{{ translate('Restock_Requests') }}</span></a>
    </div>
    <div @class(['lk-rooms__group', 'lk-pane' => $roomy])>
        <h2><span>{{ translate('what_i_hold') }}</span>@if ($roomy)<x-lk.scene name="ticket" :height="76" />@endif</h2>
        @if ($web_config['wallet_status'] == 1)
            <a href="{{ route('wallet') }}" @if (Request::is('wallet')) aria-current="page" @endif><x-lk.icon name="wallet" /><span>{{ translate('my_wallet') }}</span></a>
        @endif
        @if ($web_config['loyalty_point_status'] == 1)
            <a href="{{ route('loyalty') }}" @if (Request::is('loyalty')) aria-current="page" @endif><x-lk.icon name="star" /><span>{{ translate('my_points') }}</span></a>
        @endif
        <a href="{{ route('user-coupons') }}" @if (Request::is('user-coupons*')) aria-current="page" @endif><x-lk.icon name="ticket" /><span>{{ translate('coupons') }}</span></a>
        @if ($web_config['ref_earning_status'])
            <a href="{{ route('refer-earn') }}" @if (Request::is('refer-earn*')) aria-current="page" @endif><x-lk.icon name="gift" /><span>{{ translate('invite_a_friend_and_earn') }}</span></a>
        @endif
    </div>
    <div @class(['lk-rooms__group', 'lk-pane' => $roomy])>
        <h2><span>{{ translate('about_me') }}</span>@if ($roomy)<x-lk.scene name="pin" :height="76" />@endif</h2>
        <a href="{{ route('user-account') }}" @if (Request::is('user-account*')) aria-current="page" @endif><x-lk.icon name="user" /><span>{{ translate('my_Profile') }}</span></a>
        <a href="{{ route('account-address') }}" @if (Request::is('account-address*')) aria-current="page" @endif><x-lk.icon name="pin" /><span>{{ translate('addresses') }}</span></a>
        @if (app(\App\Services\Wholesale\WholesaleSettings::class)->areOn())
            <a href="{{ route('user-wholesale') }}" @if (Request::is('user-wholesale')) aria-current="page" @endif><x-lk.icon name="store" /><span>{{ translate('prices_for_businesses') }}</span></a>
        @endif
    </div>
    <div @class(['lk-rooms__group', 'lk-pane' => $roomy])>
        <h2><span>{{ translate('help_and_support') }}</span>@if ($roomy)<x-lk.scene name="chat" :height="76" />@endif</h2>
        <a href="{{ route('chat', ['type' => $inbox]) }}" @if (Request::is('chat/*')) aria-current="page" @endif><x-lk.icon name="message" /><span>{{ translate('inbox') }}</span>@if ($holds['unread'])<b class="is-new">{{ $holds['unread'] }}</b>@endif</a>
        <a href="{{ route('account-tickets') }}" @if (Request::is('account-ticket*') || Request::is('support-ticket*')) aria-current="page" @endif><x-lk.icon name="help" /><span>{{ translate('support_requests') }}</span>@if ($holds['tickets'])<b>{{ $holds['tickets'] }}</b>@endif</a>
    </div>
    @if (function_exists('shouldShowAuctionMenu') && shouldShowAuctionMenu() && app(\App\Services\Storefront\AuctionMarkets::class)->areOfferedHere())
        <div @class(['lk-rooms__group', 'lk-pane' => $roomy])>
            <h2><span>{{ translate('Auction') }}</span></h2>
            <a href="{{ route('auction.bids.list') }}" @if (Route::is('auction.bids.list', 'auction.bids-product-details*', 'auction.profile-view.product-details')) aria-current="page" @endif><x-lk.icon name="tag" /><span>{{ translate('My Bids') }}</span></a>
            @if (getWebConfig(name: 'auction_feature_status') && getWebConfig(name: 'active_auction_for_customer') == 1)
                <a href="{{ route('auction.acution-create-product') }}" @if (Route::is('auction.acution-create-product')) aria-current="page" @endif><x-lk.icon name="plus" /><span>{{ translate('Create Auction') }}</span></a>
            @endif
            <a href="{{ route('auction.list') }}" @if (Route::is('auction.list', 'auction.auction-update-product', 'auction.auction-recreate-product')) aria-current="page" @endif><x-lk.icon name="layers" /><span>{{ translate('Auction List') }}</span></a>
            <a href="{{ route('auction.auctions-request-list') }}" @if (Route::is('auction.auctions-request-list')) aria-current="page" @endif><x-lk.icon name="hourglass" /><span>{{ translate('Auctions Request List') }}</span></a>
            <a href="{{ route('auction.saved-products-list') }}" @if (Route::is('auction.saved-products-list')) aria-current="page" @endif><x-lk.icon name="bookmark" /><span>{{ translate('Saved Auction') }}</span></a>
            <a href="{{ route('auction.sales-report') }}" @if (Route::is('auction.sales-report')) aria-current="page" @endif><x-lk.icon name="chart" /><span>{{ translate('Auction Sales Report') }}</span></a>
            <a href="{{ route('auction.transaction-history') }}" @if (Route::is('auction.transaction-history')) aria-current="page" @endif><x-lk.icon name="receipt" /><span>{{ translate('Transaction with Admin') }}</span></a>
        </div>
    @endif
</nav>
