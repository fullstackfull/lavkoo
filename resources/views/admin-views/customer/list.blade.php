@extends('layouts.admin.app')

@section('title', translate('Customer_List'))

@section('content')
    @php
        use App\Services\Customer\WhatACustomerBought;
        use Illuminate\Support\Facades\Session;

        $currentFilters = [
            'buys'                   => requestString('buys') ?: null,
            'sort_by'                => $sorting->isAsked() ? null : request('sort_by'),
            'choose_first'           => request('choose_first'),
            'is_active'              => request('is_active'),
            'order_date'             => request('order_date'),
            'customer_joining_date'  => request('customer_joining_date'),
            'searchValue'            => request('searchValue'),
        ] + $sorting->inTheAddress();
        $kept = array_filter($currentFilters, fn ($value) => !is_null($value) && $value !== '');
        $without = fn (string ...$names): string => route('admin.customer.list', array_diff_key($kept, array_flip($names)));
        $asks = Session::get('direction') === 'rtl' ? '؟' : '?';
        $hasFilters = collect($kept)->except(['searchValue', ...array_keys($sorting->inTheAddress())])->isNotEmpty();

        // What the drawer narrowed the list to, in its own words. The state and the standing are said by the buttons that are pressed.
        $applied = array_filter([
            'order_date' => isset($kept['order_date']) ? [translate('Order_Date'), requestString('order_date')] : null,
            'customer_joining_date' => isset($kept['customer_joining_date']) ? [translate('Customer_Joining_Date'), requestString('customer_joining_date')] : null,
            'sort_by' => $sorting->isAsked() ? null : match (requestString('sort_by')) {
                'order_amount' => [translate('Sort_By'), translate('Sort_By_Order_Amount')],
                'asc' => [translate('Sort_By'), translate('Sort_By_Oldest')],
                'desc' => [translate('Sort_By'), translate('Sort_By_Newest')],
                default => null,
            },
            'choose_first' => isset($kept['choose_first']) ? [translate('Choose_First'), requestString('choose_first')] : null,
        ]);
    @endphp
    <x-k.area name="customers" />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('customers')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download"
                            :href="route('admin.customer.export', $currentFilters)">
                    {{ translate('export') }}
                </x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($totalCustomers > 0)
            <p class="k-garden__lead">
                <span>{{ translate('they_have_an_account') }}: <b class="k-num">{{ number_format($totalCustomers) }}</b></span>
                <span>{{ translate('new_this_month') }}: <b class="k-num">{{ number_format($howManyBuy['new']) }}</b></span>
            </p>
            @include('admin-views.customer.partials._how-they-buy', ['kept' => array_diff_key($kept, ['buys' => null])])
        @endif

        <x-k.data-view :selectable="true" :order="$sorting" :names="['orders' => translate('orders')]"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Name_or_Email_or_Phone')">

            <x-slot:quick>
                <a class="k-quick" href="{{ $without('is_active') }}" @if (!isset($kept['is_active'])) aria-current="true" @endif>{{ translate('all') }}</a>
                <a class="k-quick" href="{{ route('admin.customer.list', ['is_active' => 1] + $kept) }}" @if (request('is_active') === '1') aria-current="true" @endif>{{ translate('Active') }}</a>
                <a class="k-quick" href="{{ route('admin.customer.list', ['is_active' => 0] + $kept) }}" @if (request('is_active') === '0') aria-current="true" @endif>{{ translate('blocked') }}</a>
            </x-slot:quick>

            <x-slot:actions>
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#offcanvasCustomersFilter">
                    {{ translate('Filter') }}
                    @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
                </x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as $name => [$label, $asked])
                        <x-k.chip :key="$label" :without="$without($name)">{{ $asked }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.customer.list') }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <x-slot:bulk>
                <x-k.button variant="secondary" size="sm" icon="lock" data-k-bulk-action="block">
                    {{ translate('block') }}
                </x-k.button>
                <x-k.button variant="secondary" size="sm" icon="unlock" data-k-bulk-action="unblock">
                    {{ translate('unblock') }}
                </x-k.button>
                <span class="k-clients__told">{{ translate('each_customer_is_emailed_about_the_change') }}</span>
            </x-slot:bulk>

            <table @class(['k-table k-table--folds k-clients', 'is-bare' => count($customers) == 0])>
                <thead>
                <tr>
                    <th class="k-cell--pick">
                        <input type="checkbox" data-k-select-all aria-label="{{ translate('select_all') }}">
                    </th>
                    <th class="k-cell--grows">{{ translate('customer') }}</th>
                    <th class="k-cell--beats">{{ translate('the_last_half_year') }}</th>
                    <x-k.sort :order="$sorting" by="orders" class="k-table__num">{{ translate('orders') }}</x-k.sort>
                    <th class="k-table__num k-cell--spent">{{ translate('spent_on_them') }}</th>
                    <th class="k-cell--switch">{{ translate('may_sign_in') }}</th>
                    <th class="k-cell--do"><span class="visually-hidden">{{ translate('action') }}</span></th>
                </tr>
                </thead>

                <tbody data-k-rows>
                @foreach ($customers as $customer)
                    @php
                        $isWalkIn = $customer['email'] == 'walking@customer.com';
                        $name = trim($customer['f_name'] . ' ' . $customer['l_name']);
                        $bought = WhatACustomerBought::of(orders: $customer->orders ?? []);
                    @endphp
                    <tr @class(['is-blocked' => $customer['is_active'] != 1]) data-k-row="{{ $customer['id'] }}"
                        data-k-side="{{ route('admin.customer.quick-view', ['id' => $customer['id']]) }}" data-k-side-page="{{ route('admin.customer.view', [$customer['id']]) }}"
                        data-k-side-title="{{ $name }}" data-k-side-name="{{ $name }}">
                        <td class="k-cell--pick">
                            {{-- The walk-in placeholder account cannot be blocked, so it is not
                                 selectable either — an action that silently skips is worse than
                                 one that is not offered. --}}
                            @unless ($isWalkIn)
                                <input type="checkbox" data-k-row-select value="{{ $customer['id'] }}"
                                       aria-label="{{ translate('select_customer') }} {{ $customer['id'] }}">
                            @endunless
                        </td>

                        <td class="k-cell--grows">
                            <div class="k-clients__who">
                                @include('admin-views.customer.partials._face')
                                <span>
                                    <span class="k-clients__name">
                                        <a class="k-table__key" dir="auto" href="{{ route('admin.customer.view', [$customer['id']]) }}">{{ $name }}</a>
                                        @if ($customer['country'])@include('admin-views.customer.partials._country', ['country' => $customer['country']])@endif
                                    </span>
                                    <span class="k-table__under">
                                        @if ($customer['phone'])<a dir="ltr" href="tel:{{ $customer->phone }}">{{ $customer->phone }}</a>@endif
                                        @if ($customer['email'])<a dir="ltr" href="mailto:{{ $customer->email }}">{{ $customer->email }}</a>@endif
                                    </span>
                                </span>
                            </div>
                        </td>

                        <td class="k-cell--beats">
                            @include('admin-views.customer.partials._beats')
                            <span class="k-table__under">
                                @if ($bought->last)
                                    <time datetime="{{ $bought->last->toIso8601String() }}" title="{{ dateForItsReaders($bought->last, 'l j F Y g:i A') }}">{{ translate('last_order_placed') }} {{ dateForItsReaders($bought->last, $bought->last->isCurrentYear() ? 'j F' : 'j F Y') }}</time>
                                @else
                                    {{ translate('joined') }} {{ dateForItsReaders($customer['created_at'], 'j F Y') }}
                                @endif
                            </span>
                        </td>

                        <td class="k-table__num" data-k-name="{{ translate('orders') }}">
                            <span class="k-num">{{ $customer?->orders?->count() ?? 0 }}</span>
                        </td>

                        <td @class(['k-table__num k-cell--spent', 'is-nothing' => !$bought->spent]) data-k-name="{{ translate('spent_on_them') }}">
                            @foreach (array_slice($bought->spent, 0, 2) as $sum)<span class="k-num">{{ $sum }}</span>@endforeach
                            @if (count($bought->spent) > 2)<span class="k-table__under">{{ translate('and_other_currencies') }}: <span class="k-num">{{ count($bought->spent) - 2 }}</span></span>@endif
                        </td>

                        <td class="k-cell--switch">
                            @if ($isWalkIn)
                                <x-k.badge :dot="false">{{ translate('default') }}</x-k.badge>
                            @else
                                {{-- Kept as the project's confirm-modal switcher: blocking locks the
                                     customer out and emails them, so it keeps its confirmation step. --}}
                                <form action="{{ route('admin.customer.status-update') }}" method="post"
                                      id="customer-status{{ $customer['id'] }}-form" class="no-reload-form">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $customer['id'] }}">
                                    <label class="switcher" for="customer-status{{ $customer['id'] }}">
                                        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="is_active"
                                               id="customer-status{{ $customer['id'] }}"
                                               {{ $customer['is_active'] == 1 ? 'checked' : '' }}
                                               aria-label="{{ translate('may_sign_in') }} {{ $name }}"
                                               data-modal-type="input-change-form"
                                               data-modal-form="#customer-status{{ $customer['id'] }}-form"
                                               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/customer-block-on.png') }}"
                                               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/customer-block-off.png') }}"
                                               data-on-title="{{ translate('want_to_unblock') . ' ' . $customer['f_name'] . ' ' . $customer['l_name'] . $asks }}"
                                               data-off-title="{{ translate('want_to_block') . ' ' . $customer['f_name'] . ' ' . $customer['l_name'] . $asks }}"
                                               data-on-message="<p>{{ translate('they_can_sign_in_again_and_are_told_by_email') }}</p>"
                                               data-off-message="<p>{{ translate('they_are_signed_out_now_cannot_sign_in_and_are_told_by_email') }}</p><p>{{ translate('their_orders_their_wallet_and_their_points_stay_as_they_are') }}</p>"
                                               data-on-confirm-text="{{ translate('unblock') }}"
                                               data-off-confirm-text="{{ translate('block') }}">
                                        <span class="switcher_control"></span>
                                    </label>
                                </form>
                            @endif
                        </td>

                        <td class="k-cell--do">
                            <div class="k-table__actions">
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('view') }}" aria-label="{{ translate('view') }}" data-k-side-open aria-controls="k-side" aria-expanded="false"
                                   href="{{ route('admin.customer.view', [$customer['id']]) }}">
                                    <x-k.icon name="eye" :size="16" />
                                </a>
                                @if ($customer['id'] != '0')
                                    <a href="javascript:" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete delete-data"
                                       title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="customer-{{ $customer['id'] }}">
                                        <x-k.icon name="trash" :size="16" />
                                    </a>
                                    <form action="{{ route('admin.customer.delete', [$customer['id']]) }}"
                                          method="post" id="customer-{{ $customer['id'] }}">
                                        @csrf @method('delete')
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($customers) == 0)
                <x-k.empty :scene="$kept ? 'search_none' : 'door'" :title="translate('no_customer_found')"
                           :text="$hasFilters ? translate('no_customer_matches_the_filters_you_applied') : ($kept ? translate('no_name_number_or_address_holds_these_words') : translate('whoever_opens_an_account_in_the_shop_appears_here'))">
                    @if ($kept)
                        <x-slot:action>
                            <x-k.button variant="secondary" :href="route('admin.customer.list')">
                                {{ translate('clear_all') }}
                            </x-k.button>
                        </x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($customers->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $customers->firstItem() }}–{{ $customers->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $customers->total() }}</span>
                    </span>
                    <div>{!! $customers->appends($currentFilters)->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @include('admin-views.customer.partials._filter')
@endsection

@push('script')
    <script>
        "use strict";
        (function () {
            var view = document.querySelector('[data-k-selectable]');
            if (!view) return;

            var endpoint = @json(route('admin.customer.bulk-status'));
            var csrf = document.querySelector('meta[name="csrf-token"]');
            var labels = {
                confirm: @json(translate('apply_this_to')),
                customers: @json(translate('customers')),
                notice: @json(translate('each_customer_is_emailed_about_the_change')),
                working: @json(translate('updating_customers')),
                failed: @json(translate('could_not_update_the_customers')),
            };

            view.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-k-bulk-action]');
                if (!trigger) return;

                var ids = Kohl.selectedIds(view);
                if (!ids.length) return;
                // The email is the part people do not expect, so it is in the confirmation.
                if (!confirm(labels.confirm + ' ' + ids.length + ' ' + labels.customers + '?\n' + labels.notice)) return;

                trigger.disabled = true;
                Kohl.toast({title: labels.working, duration: 2000});

                fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
                    },
                    body: JSON.stringify({ids: ids, action: trigger.getAttribute('data-k-bulk-action')})
                })
                    .then(function (response) { return response.json(); })
                    .then(function (body) {
                        Kohl.toast({title: body.message || labels.failed, tone: body.status === 1 ? 'success' : 'danger'});
                        if (body.updated) setTimeout(function () { location.reload(); }, 1200);
                        else trigger.disabled = false;
                    })
                    .catch(function () {
                        Kohl.toast({title: labels.failed, tone: 'danger'});
                        trigger.disabled = false;
                    });
            });
        })();
    </script>
@endpush
