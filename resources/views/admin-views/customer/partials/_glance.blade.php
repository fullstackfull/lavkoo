{{-- A customer read beside their list. Expects what App\Services\Customer\CustomerAtAGlance::of() answers. --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Utils\Helpers;

    $mayOpenOrders = Helpers::module_permission_check('orders');
@endphp
<div class="k-glance">
    <header class="k-glance__lead k-person">
        @include('admin-views.customer.partials._face')
        <div class="k-person__said">
            <p class="k-glance__when">{{ translate('customer_since') }} {{ dateForItsReaders($customer['created_at'], 'j F Y') }}</p>
            <div class="k-glance__tags">
                @if ($customer['country'])<x-k.badge :dot="false">{{ AddressCountry::readable($customer['country']) }}</x-k.badge>@endif
                @if ($customer['is_active'] != 1)<x-k.badge tone="danger">{{ translate('blocked') }}</x-k.badge>@endif
            </div>
        </div>
        <div class="k-person__reach">
            @if ($customer['phone'])<a class="k-round" href="tel:{{ $customer['phone'] }}" aria-label="{{ translate('Phone') }} {{ $customer['phone'] }}" title="{{ $customer['phone'] }}"><x-k.icon name="phone" :size="18" /></a>@endif
            @if ($customer['email'])<a class="k-round" href="mailto:{{ $customer['email'] }}" aria-label="{{ translate('email') }} {{ $customer['email'] }}" title="{{ $customer['email'] }}"><x-k.icon name="mail" :size="18" /></a>@endif
        </div>
    </header>

    <section class="k-glance__part">
        <h3 class="k-glance__title">{{ translate('purchases') }}</h3>
        @if ($bought->last)
            @include('admin-views.customer.partials._beats')
            <p class="k-person__beat"><span>{{ translate('the_last_half_year') }}</span> <span>{{ translate('last_purchase') }} {{ dateForItsReaders($bought->last, 'j F') }}</span></p>
        @endif
        <dl class="k-person__spent">
            <div><dt>{{ translate('orders') }}</dt><dd class="k-num">{{ number_format($bought->count) }}</dd></div>
            @if ($bought->spent)
                <div><dt>{{ translate('spent_on_them') }}</dt><dd>@foreach ($bought->spent as $sum)<span class="k-num">{{ $sum }}</span>@endforeach</dd></div>
            @endif
        </dl>
    </section>

    @if ($lastOrders->isNotEmpty())
        <section class="k-glance__part">
            <h3 class="k-glance__title">{{ translate('last_orders') }}</h3>
            <ul class="k-person__orders">
                @foreach ($lastOrders as $order)
                    <li>
                        <span class="k-person__order">
                            @if ($mayOpenOrders)<a class="k-num" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">{{ $order['id'] }}</a>@else<b class="k-num">{{ $order['id'] }}</b>@endif
                            <small>{{ dateForItsReaders($order['created_at'], 'j F') }}</small>
                        </span>
                        <x-k.state :status="$order['order_status']">{{ translate($order['order_status'] === 'processing' ? 'packaging' : ($order['order_status'] === 'failed' ? 'failed_to_deliver' : str_replace('_', ' ', $order['order_status']))) }}</x-k.state>
                        <span class="k-num">{{ orderMoney(order: $order, amount: $order['order_amount']) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($holds || $returns || $openTickets)
        <dl class="k-glance__facts">
            @if ($holds)
                @foreach ($holds['wallet'] as $purse)
                    <div><dt>{{ translate('wallet') }}{{ $purse['where'] ? ' - ' . $purse['where'] : '' }}</dt><dd class="k-num">{{ $purse['says'] }}</dd></div>
                @endforeach
                @foreach ($holds['points'] as $purse)
                    <div><dt>{{ translate('loyalty_point') }}{{ $purse['where'] ? ' - ' . $purse['where'] : '' }}</dt><dd class="k-num">{{ $purse['says'] }}</dd></div>
                @endforeach
            @endif
            @if ($returns)<div><dt>{{ translate('returns') }}</dt><dd class="k-num">{{ number_format($returns) }}</dd></div>@endif
            @if ($openTickets)
                <div>
                    <dt>{{ translate('open_tickets') }}</dt>
                    <dd><span class="k-num">{{ number_format($openTickets) }}</span> <a href="{{ route('admin.support-ticket.singleTicket', $lastTicket['id']) }}" dir="auto">{{ $lastTicket['subject'] }}</a></dd>
                </div>
            @endif
        </dl>
    @endif

    <footer class="k-glance__papers">
        <a class="k-btn k-btn--secondary" href="{{ route('admin.customer.view', ['user_id' => $customer['id']]) }}"><x-k.icon name="user" :size="17" /> {{ translate('open_the_file') }}</a>
    </footer>
</div>
