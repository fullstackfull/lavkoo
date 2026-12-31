@php use App\Models\Profile\ProfileLink; use App\Services\Profiles\Credit\OrderCredit; use App\Services\Profiles\ProfileSettingWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('links_and_orders'))

@section('content')
    <x-k.area name="people" script />
    <div class="content container-fluid k-people">
        <x-k.page-header :title="$card['name'] ?: $profile->slug" :subtitle="translate('what_they_share_and_which_orders_came_by_it')" :back="route('admin.profiles.edit', $profile)" :backLabel="translate('open_the_page')">
            <x-slot:actions>
                <form method="post" action="{{ route('admin.profiles.links.export', ['profile' => $profile, 'days' => $days]) }}" class="m-0">@csrf<button class="k-btn k-btn--secondary"><x-k.icon name="download" :size="16" /> {{ translate('these_orders_as_a_file') }}</button></form>
            </x-slot:actions>
        </x-k.page-header>

        @if ($errors->any())<div class="k-word k-word--danger" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        @include('admin-views.profiles._brought', ['address' => route('admin.profiles.links.show', $profile)])

        <div class="k-people__halves">
            <div>
                <x-k.pane class="k-people__room" :title="translate('links')">
                    @include('admin-views.profiles._links', ['links' => $profile->links, 'turn' => static fn (ProfileLink $link): string => route('admin.profiles.links.turn', [$profile, $link->id])])
                </x-k.pane>
                @if ($canBeMade)
                    @include('admin-views.profiles._link-new', ['action' => route('admin.profiles.links.make', $profile)])
                @else
                    <div class="k-word k-word--warning"><x-k.icon name="alert" :size="17" /><p>{{ translate('links_need_the_visits_of_the_shop_which_are_not_installed_here') }}</p></div>
                @endif
            </div>
            <div>
                <x-k.pane class="k-people__room" :title="translate('coupons')" :note="translate('ordinary_coupons_of_the_shop')">
                    @if ($profile->coupons->isEmpty())<x-k.empty icon="ticket" :title="translate('no_coupon_of_theirs')" :text="translate('make_a_coupon_first_and_then_give_it_to_them_here')" />@endif
                    <ul class="k-people__shared">
                        @foreach ($profile->coupons as $given)
                            <li>
                                <div class="k-people__code">
                                    <span><b><bdi dir="ltr">{{ $given->coupon?->code ?? translate('this_coupon_is_gone') }}</bdi></b>@if ($given->coupon)<small>{{ translate('valid_until') }} <bdi>{{ dateForItsReaders($given->coupon->expire_date, 'j F Y') }}</bdi></small>@endif</span>
                                    <dl><div><dt>{{ translate('orders') }}</dt><dd>{{ number_format($figures['coupons'][$given->coupon_id] ?? 0) }}</dd></div></dl>
                                </div>
                                <form method="post" action="{{ route('admin.profiles.links.take-coupon', [$profile, $given->id]) }}">@csrf<button class="k-btn k-btn--ghost" data-k-sure="{{ translate('orders_with_this_coupon_count_for_nobody_any_more_question') }}">{{ translate('take_it_away') }}</button></form>
                            </li>
                        @endforeach
                    </ul>
                    <form method="post" action="{{ route('admin.profiles.links.give-coupon', $profile) }}" class="k-people__give">
                        @csrf
                        @if ($free->isEmpty())
                            <p>{{ translate('every_coupon_that_runs_belongs_to_somebody') }}</p>
                        @else
                            <label for="coupon_id">{{ translate('give_them_a_coupon') }}</label>
                            <select class="form-select" id="coupon_id" name="coupon_id" required>@foreach ($free as $coupon)<option value="{{ $coupon->id }}">{{ sideBySide([$coupon->code, $coupon->title]) }}</option>@endforeach</select>
                            <button class="k-btn k-btn--secondary">{{ translate('give') }}</button>
                        @endif
                        <a href="{{ route('admin.coupon.add') }}">{{ translate('coupons_of_the_shop') }}</a>
                    </form>
                </x-k.pane>
            </div>
        </div>

        <x-k.pane class="k-people__room" :title="translate('the_last_orders')" :note="$orders->isEmpty() ? null : (string) $orders->count()">
            @if ($orders->isEmpty())
                <x-k.empty icon="cart" :title="translate('no_order_in_this_time')" :text="translate('an_order_stands_here_when_its_customer_opened_a_link_or_entered_a_coupon_of_this_person')" />
            @else
                <div class="table-responsive">
                    <table class="k-table k-people__orders">
                        <thead><tr><th>{{ translate('order') }}</th><th>{{ translate('date') }}</th><th>{{ translate('came_by') }}</th><th>{{ translate('Status') }}</th><th class="text-end">{{ translate('paid_for_the_products') }}</th></tr></thead>
                        <tbody>
                            @foreach ($orders as $order)
                                <tr @class(['is-lost' => $order->is_lost])>
                                    <td><a href="{{ route('admin.orders.details', $order->order_id) }}"><bdi>{{ $order->order_id }}</bdi></a></td>
                                    <td>{{ dateForItsReaders($order->created_at, 'j F g:i A') }}</td>
                                    <td>{{ ProfileSettingWords::cameBy($order->basis) }}@if ($order->basis === OrderCredit::BY_CODE) <bdi dir="ltr">{{ $order->coupon_code }}</bdi>@endif</td>
                                    <td><x-k.state :status="$order->order_status">{{ ProfileSettingWords::stateOfAnOrder($order->order_status) }}</x-k.state></td>
                                    <td class="text-end"><span class="k-num">{{ $order->is_lost ? translate('not_counted') : orderMoney(order: $order, amount: $order->sale) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-k.pane>
    </div>
@endsection
