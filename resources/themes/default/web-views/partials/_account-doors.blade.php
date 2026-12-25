@php($inbox = getWebConfig(name: 'business_mode') == 'multi' ? 'vendor' : 'delivery-man')
<nav class="lk-doors" aria-label="{{ translate('menu') }}">
    @foreach ([
        ['icon' => 'bag', 'url' => route('account-oder'), 'label' => translate('my_order'), 'main' => true, 'shown' => true],
        ['icon' => 'heart', 'url' => route('wishlists'), 'label' => translate('wish_list'), 'main' => true, 'shown' => true],
        ['icon' => 'wallet', 'url' => route('wallet'), 'label' => translate('my_wallet'), 'main' => true, 'shown' => ($web_config['wallet_status'] ?? 0) == 1],
        ['icon' => 'award', 'url' => route('loyalty'), 'label' => translate('my_loyalty_point'), 'main' => true, 'shown' => ($web_config['loyalty_point_status'] ?? 0) == 1],
        ['icon' => 'pin', 'url' => route('account-address'), 'label' => translate('my_Address'), 'main' => false, 'shown' => true],
        ['icon' => 'chat', 'url' => route('chat', ['type' => $inbox]), 'label' => translate('inbox'), 'main' => false, 'shown' => true],
        ['icon' => 'truck', 'url' => route('track-order.index'), 'label' => translate('track_order'), 'main' => false, 'shown' => true],
        ['icon' => 'ticket', 'url' => route('user-coupons'), 'label' => translate('coupons'), 'main' => false, 'shown' => true],
        ['icon' => 'bell', 'url' => route('user-restock-requests'), 'label' => translate('Restock_Requests'), 'main' => false, 'shown' => true],
        ['icon' => 'help', 'url' => route('account-tickets'), 'label' => translate('support_ticket'), 'main' => false, 'shown' => true],
        ['icon' => 'gift', 'url' => route('refer-earn'), 'label' => translate('refer_&_earn'), 'main' => false, 'shown' => (bool) ($web_config['ref_earning_status'] ?? false)],
    ] as $door)
        @if ($door['shown'])
            <a class="lk-door {{ $door['main'] ? '' : 'd-lg-none' }}" href="{{ $door['url'] }}">
                <i class="lk-i lk-i-{{ $door['icon'] }}" aria-hidden="true"></i>
                <span>{{ $door['label'] }}</span>
            </a>
        @endif
    @endforeach
</nav>
