{{-- The customer at the other end of a conversation. Expects `known`, what App\Services\Support\WhatIsKnownOfWhoWrites::ofCustomer() answers. --}}
@php
    use App\Utils\Helpers;

    $mayOpenOrders = Helpers::module_permission_check('orders');
@endphp
@if (!$known)
    <p class="k-parley__gone"><x-k.icon name="user" :size="19" /> {{ translate('their_account_is_gone') }}</p>
@else
    @php
        $customer = $known['customer'];
        $name = trim($customer['f_name'] . ' ' . $customer['l_name']);
        $phone = $customer['phone'];
    @endphp
    <section class="k-parley__person">
        <x-k.avatar class="k-face" :name="$name" :src="data_get($customer->image_full_url, 'status') == 200 ? getStorageImages(path: $customer->image_full_url, type: 'backend-profile') : null" />
        <h3><a href="{{ route('admin.customer.view', ['user_id' => $customer['id']]) }}"><bdi>{{ $name }}</bdi></a></h3>
        <p>{{ translate('customer_since') }} {{ dateForItsReaders($customer['created_at'], 'F Y') }}</p>
        @if ($customer['is_active'] != 1)<x-k.badge tone="danger">{{ translate('blocked') }}</x-k.badge>@endif
        <ul>
            @if ($phone)<li><a href="tel:{{ $phone }}"><x-k.icon name="phone" :size="17" /> <bdi dir="ltr">{{ $phone }}</bdi></a></li>@endif
            @if ($customer['email'])<li><a href="mailto:{{ $customer['email'] }}"><x-k.icon name="mail" :size="17" /> <bdi>{{ $customer['email'] }}</bdi></a></li>@endif
        </ul>
    </section>
    <section class="k-parley__part">
        <h3>{{ translate('last_orders') }} @if ($known['bought']->count)<span class="k-num">{{ number_format($known['bought']->count) }}</span>@endif</h3>
        @if ($known['lastOrders']->isEmpty())
            <p class="k-parley__none">{{ translate('no_order_yet') }}</p>
        @else
            @include('admin-views.support-ticket.partials._last-orders', ['orders' => $known['lastOrders']])
            @if ($known['bought']->spent)
                <dl class="k-parley__spent"><dt>{{ translate('spent_on_them') }}</dt>@foreach ($known['bought']->spent as $sum)<dd class="k-num">{{ $sum }}</dd>@endforeach</dl>
            @endif
        @endif
    </section>
    @if ($known['openTickets'] > 1 || ($known['openTickets'] && empty($ticket)))
        <section class="k-parley__part">
            <h3><a href="{{ route('admin.support-ticket.view', ['searchValue' => $name, 'status' => 'open']) }}">{{ translate('open_tickets') }}</a> <span class="k-num">{{ number_format($known['openTickets']) }}</span></h3>
        </section>
    @endif
@endif
