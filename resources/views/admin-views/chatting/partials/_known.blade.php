{{-- Who writes. Expects `userType` and `known`, what App\Services\Support\WhatIsKnownOfWhoWrites answers. --}}
@php
    use App\Utils\Helpers;
@endphp
@if ($userType == 'customer')
    @include('admin-views.support-ticket.partials._customer')
@elseif ($known)
    @php
        $rider = $known['deliveryMan'];
        $name = trim($rider['f_name'] . ' ' . $rider['l_name']);
        $phone = $rider['country_code'] . $rider['phone'];
    @endphp
    <section class="k-parley__person">
        <x-k.avatar class="k-face" :name="$name" :src="data_get($rider->image_full_url, 'status') == 200 ? getStorageImages(path: $rider->image_full_url, type: 'backend-profile') : null" />
        <h3><a href="{{ route('admin.delivery-man.earning-statement-overview', $rider['id']) }}"><bdi>{{ $name }}</bdi></a></h3>
        <p>{{ $rider['is_active'] != 1 ? translate('inactive') : ($rider['is_online'] ? translate('is_working_now') : translate('delivery_man')) }}</p>
        <ul>
            @if ($rider['phone'])<li><a href="tel:{{ $phone }}" id="profile_phone"><x-k.icon name="phone" :size="17" /> <bdi dir="ltr">{{ $phone }}</bdi></a></li>@endif
            @if ($rider['email'])<li><a href="mailto:{{ $rider['email'] }}"><x-k.icon name="mail" :size="17" /> <bdi>{{ $rider['email'] }}</bdi></a></li>@endif
        </ul>
    </section>
    @if ($known['delivered'] !== null)
        <section class="k-parley__part">
            <x-k.facts lines>
                <div><dt>{{ translate('orders_in_their_hands') }}</dt><dd class="k-num">{{ number_format($known['onTheWay']) }}</dd></div>
                <div><dt>{{ translate('orders_they_brought') }}</dt><dd class="k-num">{{ number_format($known['delivered']) }}</dd></div>
            </x-k.facts>
        </section>
        @if ($known['lastOrders']->isNotEmpty())
            <section class="k-parley__part">
                <h3>{{ translate('last_orders') }}</h3>
                @include('admin-views.support-ticket.partials._last-orders', ['orders' => $known['lastOrders'], 'mayOpenOrders' => Helpers::module_permission_check('orders')])
            </section>
        @endif
    @endif
@endif
