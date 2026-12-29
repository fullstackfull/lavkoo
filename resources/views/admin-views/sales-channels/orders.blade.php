@extends('layouts.admin.app')

@use('Illuminate\Support\Arr')

@section('title', translate('Unified_Orders'))

@section('content')
    @php
        $isSifted = (bool) array_filter($filters);
        $isDeeplySifted = (bool) array_filter(Arr::except($filters, ['q', 'review', 'returns']));
        $theDay = null;
    @endphp
    <x-k.area name="channels" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Unified_Orders')" :subtitle="translate('unified_orders_subtitle')" />
        @include('admin-views.sales-channels.partials._way', ['here' => 'orders'])

        <form method="GET" action="{{ route('admin.sales-channels.orders.index') }}" class="k-sift">
            <div class="k-sift__first">
                <label class="k-sift__find"><x-k.icon name="search" :size="19" /><input type="search" id="filter-q" name="q" value="{{ $filters['q'] }}" aria-label="{{ translate('search') }}" placeholder="{{ translate('order_package_or_tracking_number') }}"></label>
                <label class="k-sift__mark" for="filter-review"><input type="checkbox" id="filter-review" name="review" value="1" @checked($filters['review'])><span>{{ translate('needs_review_only') }}</span></label>
                <label class="k-sift__mark" for="filter-returns"><input type="checkbox" id="filter-returns" name="returns" value="awaiting" @checked($filters['returns'])><span>{{ translate('awaiting_a_restock_decision') }}</span></label>
                <x-k.button type="submit" variant="primary">{{ translate('filter') }}</x-k.button>
                @if ($isSifted)<a class="k-sift__none" href="{{ route('admin.sales-channels.orders.index') }}">{{ translate('reset') }}</a>@endif
            </div>
            <details @if ($isDeeplySifted) open @endif>
                <summary>{{ translate('more_questions') }}</summary>
                <div class="k-askings">
                    <x-k.field :label="translate('channel')" for="filter-channel">
                        <select class="form-select" id="filter-channel" name="channel">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($channels as $channel)
                                <option value="{{ $channel->value }}" @selected($filters['channel'] === $channel->value)>{{ translate($channel->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('channel_account')" for="filter-account">
                        <select class="form-select" id="filter-account" name="account">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected($filters['account'] === $account->id)>{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('status')" for="filter-status">
                        <select class="form-select" id="filter-status" name="status">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ translate($status->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('fulfillment_mode')" for="filter-mode">
                        <select class="form-select" id="filter-mode" name="mode">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($modes as $mode)
                                <option value="{{ $mode->value }}" @selected($filters['mode'] === $mode->value)>{{ translate($mode->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('execution_policy')" for="filter-policy">
                        <select class="form-select" id="filter-policy" name="policy">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($policies as $policy)
                                <option value="{{ $policy->value }}" @selected($filters['policy'] === $policy->value)>{{ translate($policy->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('shipment_link')" for="filter-link">
                        <select class="form-select" id="filter-link" name="link">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($linkStates as $state)
                                <option value="{{ $state }}" @selected($filters['link'] === $state)>{{ $state === 'undecided' ? translate('not_decided_yet') : $labels->shipmentLinkState($state) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('purchased_from')" for="filter-from">
                        <label class="k-day k-day--field"><b class="k-day__said">{{ translate('any_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" id="filter-from" name="from" value="{{ $filters['from'] }}" aria-label="{{ translate('purchased_from') }}"></label>
                    </x-k.field>
                    <x-k.field :label="translate('purchased_to')" for="filter-to">
                        <label class="k-day k-day--field"><b class="k-day__said">{{ translate('any_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" id="filter-to" name="to" value="{{ $filters['to'] }}" aria-label="{{ translate('purchased_to') }}"></label>
                    </x-k.field>
                </div>
            </details>
        </form>

        @if ($orders->isEmpty())
            @if (array_filter($filters))
                <x-k.empty scene="search_none" :title="translate('no_order_matches_the_filters')" :text="translate('no_order_matches_the_filters_help')">
                    <x-slot:action><x-k.button :href="route('admin.sales-channels.orders.index')">{{ translate('reset') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="bag_empty" :title="translate('no_channel_orders_yet')" :text="translate('no_channel_orders_yet_help')">
                    <x-slot:action><x-k.button variant="primary" :href="route('admin.sales-channels.index')">{{ translate('Channels_Hub') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @endif
        @else
            <div class="k-arrivals">
                @foreach ($orders as $order)
                    @php
                        $day = $order->purchased_at ? dateForItsReaders(date: $order->purchased_at, format: 'j F Y') : translate('unknown_value');
                        $isNewDay = $day !== $theDay;
                        $theDay = $day;
                        $isLinked = $order->shipment_link_state === 'linked';
                    @endphp
                    @if ($isNewDay)<h2>{{ $day }}</h2>@endif
                    <article @class(['is-asking' => $order->review_reason])>
                        <div class="k-arrivals__who">
                            <h3><a href="{{ route('admin.sales-channels.orders.show', $order) }}"><bdi>{{ $order->external_order_id }}</bdi></a></h3>
                            <p>{{ translate(($order->account?->channelCode()?->labelKey()) ?? 'channel') }}@if ($order->account): <bdi>{{ $order->account->name }}</bdi>@endif</p>
                            <p>{{ translate('seller') }}: {{ $order->seller_id === 0 ? translate('platform') : '#' . $order->seller_id }}</p>
                            @if ($order->external_package_id !== '')<p>{{ translate('package') }}: <bdi>{{ $order->external_package_id }}</bdi></p>@endif
                        </div>
                        <ol class="k-strand">
                            <li class="is-done"><i aria-hidden="true"></i>
                                <b @if ($order->external_status) data-k-tip="{{ translate('at_the_channel') }}: {{ $order->external_status }}" @endif>{{ translate($order->orderStatus()->labelKey()) }}</b>
                                @if ($order->external_status)<small class="visually-hidden">{{ translate('at_the_channel') }}: <bdi>{{ $order->external_status }}</bdi></small>@endif
                                <small>{{ translate($order->fulfillmentMode()->labelKey()) }}</small>
                                @if (($order->snapshot['is_cod'] ?? false) === true)<small class="is-cod"><span>{{ translate('cash_on_delivery') }}</span></small>@endif
                            </li>
                            <li @class(['is-asking' => $order->review_reason, 'is-done' => ! $order->review_reason && $order->execution_policy && $order->execution_policy !== 'manual_review'])><i aria-hidden="true"></i>
                                <b>{{ $order->execution_policy ? $labels->executionPolicy($order->execution_policy) : translate('not_handled_yet') }}</b>
                                @if ($order->review_reason)<small>@include('admin-views.sales-channels.partials._reason', ['reason' => $order->review_reason])</small>@endif
                            </li>
                            <li @class(['is-done' => $isLinked, 'is-asking' => in_array($order->shipment_link_state, ['needs_review', 'conflict'], true)])><i aria-hidden="true"></i>
                                <b>{{ $order->shipment_link_state === null ? translate('not_decided_yet') : $labels->shipmentLinkState($order->shipment_link_state) }}</b>
                                @if ($order->tracking_number)<small><bdi>{{ $order->tracking_number }}</bdi></small>@endif
                            </li>
                        </ol>
                        <p class="k-arrivals__sum">@include('admin-views.sales-channels.partials._money', ['amount' => $order->order_total, 'currency' => $order->currency])</p>
                    </article>
                @endforeach
            </div>
            @if ($orders->hasPages())<div class="mt-4">{{ $orders->links() }}</div>@endif
            <p class="k-underword">{{ translate('channel_orders_are_not_storefront_orders') }}</p>
        @endif
    </div>
@endsection
