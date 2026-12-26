@extends('layouts.admin.app')

@use('App\Services\Reports\WalletBonusReport')
@use('App\Utils\Helpers')

@section('title', translate('wallet_bonus'))

@section('content')
    <div class="content container-fluid ">
        <!-- Page Title -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 pb-2">
            <h1 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                {{translate('transaction_report')}}
            </h1>

            <div class="text-primary d-flex align-items-center gap-3 font-weight-bolder">
                {{translate('how_it_works')}}
                <div class="ripple-animation" data-bs-toggle="modal" data-bs-target="#howItWorksModal">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18" fill="none" class="svg replaced-svg">
                        <path d="M9.00033 9.83268C9.23644 9.83268 9.43449 9.75268 9.59449 9.59268C9.75449 9.43268 9.83421 9.2349 9.83366 8.99935V5.64518C9.83366 5.40907 9.75366 5.21463 9.59366 5.06185C9.43366 4.90907 9.23588 4.83268 9.00033 4.83268C8.76421 4.83268 8.56616 4.91268 8.40616 5.07268C8.24616 5.23268 8.16644 5.43046 8.16699 5.66602V9.02018C8.16699 9.25629 8.24699 9.45074 8.40699 9.60352C8.56699 9.75629 8.76477 9.83268 9.00033 9.83268ZM9.00033 13.166C9.23644 13.166 9.43449 13.086 9.59449 12.926C9.75449 12.766 9.83421 12.5682 9.83366 12.3327C9.83366 12.0966 9.75366 11.8985 9.59366 11.7385C9.43366 11.5785 9.23588 11.4988 9.00033 11.4993C8.76421 11.4993 8.56616 11.5793 8.40616 11.7393C8.24616 11.8993 8.16644 12.0971 8.16699 12.3327C8.16699 12.5688 8.24699 12.7668 8.40699 12.9268C8.56699 13.0868 8.76477 13.1666 9.00033 13.166ZM9.00033 17.3327C7.84755 17.3327 6.76421 17.1138 5.75033 16.676C4.73644 16.2382 3.85449 15.6446 3.10449 14.8952C2.35449 14.1452 1.76088 13.2632 1.32366 12.2493C0.886437 11.2355 0.667548 10.1521 0.666992 8.99935C0.666992 7.84657 0.885881 6.76324 1.32366 5.74935C1.76144 4.73546 2.35505 3.85352 3.10449 3.10352C3.85449 2.35352 4.73644 1.7599 5.75033 1.32268C6.76421 0.88546 7.84755 0.666571 9.00033 0.666016C10.1531 0.666016 11.2364 0.884905 12.2503 1.32268C13.2642 1.76046 14.1462 2.35407 14.8962 3.10352C15.6462 3.85352 16.24 4.73546 16.6778 5.74935C17.1156 6.76324 17.3342 7.84657 17.3337 8.99935C17.3337 10.1521 17.1148 11.2355 16.677 12.2493C16.2392 13.2632 15.6456 14.1452 14.8962 14.8952C14.1462 15.6452 13.2642 16.2391 12.2503 16.6768C11.2364 17.1146 10.1531 17.3332 9.00033 17.3327ZM9.00033 15.666C10.8475 15.666 12.4206 15.0168 13.7195 13.7185C15.0184 12.4202 15.6675 10.8471 15.667 8.99935C15.667 7.15213 15.0178 5.57907 13.7195 4.28018C12.4212 2.98129 10.8481 2.33213 9.00033 2.33268C7.1531 2.33268 5.58005 2.98185 4.28116 4.28018C2.98227 5.57852 2.3331 7.15157 2.33366 8.99935C2.33366 10.8466 2.98283 12.4196 4.28116 13.7185C5.57949 15.0174 7.15255 15.6666 9.00033 15.666Z" fill="currentColor"></path>
                    </svg>
                </div>
            </div>

            <div class="modal fade" id="howItWorksModal" tabindex="-1" aria-labelledby="howItWorksModal" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header border-0 pb-0 d-flex justify-content-end">
                            <button type="button" class="btn-close border-0" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><i class="tio-clear"></i></button>
                        </div>
                        <div class="modal-body px-4 px-sm-5 pt-0 text-center">
                            <div class="d-flex flex-column align-items-center gap-2">
                                <img width="80" class="mb-3" src="{{dynamicAsset(path: 'public/assets/back-end/img/para.png')}}" loading="lazy" alt="">
                                <h4 class="lh-md">{{ translate('Wallet_bonus_is_only_applicable_when_a_customer_add_fund_to_wallet_via_outside_payment_gateway_!') }}</h4>
                                <p>{{ translate('Customer_will_get_extra_amount_to_his_/_her_wallet_additionally_with_the_amount_he_/_she_added_from_other_payment_gateways._The_bonus_amount_will_be_deduct_from_admin_wallet_&_will_consider_as_admin_expense') }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- End Page Title -->

        <!-- Inlile Menu -->
        @include('admin-views.report.transaction-report-inline-menu')
        <!-- End Inlile Menu -->

        <div class="card k-report-filter">
            <div class="card-body">
                <form action="{{ route('admin.transaction.wallet-bonus') }}" id="form-data" method="GET">
                    <h3 class="mb-3">{{ translate('filter_Data') }}</h3>
                    @if ($filters['search'])
                        <input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @endif
                    <div class="row g-3 align-items-end">
                        <div class="col-sm-6 col-md-3">
                            <label class="mb-2" for="country">{{ translate('storefront') }}</label>
                            <div class="select-wrapper">
                                <select name="country" id="country" class="form-select">
                                    <option value="all">{{ translate('all_stores') }}</option>
                                    @foreach ($countries as $code => $country)
                                        <option value="{{ $code }}" @selected($filters['country'] === $code)>{{ $country }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <label class="mb-2" for="customer_id">{{ translate('customer') }}</label>
                            <div class="select-wrapper">
                                <select name="customer_id" id="customer_id" class="form-select">
                                    <option value="all">{{ translate('All_Customers') }}</option>
                                    @foreach ($customers as $customer)
                                        <option value="{{ $customer->id }}" @selected($filters['customer'] === $customer->id)>{{ $customer->f_name }} {{ $customer->l_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <label class="mb-2" for="payment_method">{{ translate('payment_method') }}</label>
                            <div class="select-wrapper">
                                <select name="payment_method" id="payment_method" class="form-select">
                                    <option value="all">{{ translate('all') }}</option>
                                    @foreach ($paymentMethods as $method)
                                        <option value="{{ $method }}" @selected($filters['payment_method'] === $method)>{{ translateIfKnown(str_replace('_', ' ', $method)) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <label class="mb-2" for="date_type">{{ translate('select_Date') }}</label>
                            <div class="select-wrapper">
                                <select class="form-select" name="date_type" id="date_type">
                                    @foreach (WalletBonusReport::periods() as $period => $nameOfThePeriod)
                                        <option value="{{ $period }}" @selected($filters['period'] === $period)>{{ $nameOfThePeriod }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3" id="from_div">
                            <label class="mb-2" for="from_date">{{ translate('Start_Date') }}</label>
                            <input type="date" name="from" value="{{ $filters['from']?->format('Y-m-d') }}" id="from_date" class="form-control">
                        </div>
                        <div class="col-sm-6 col-md-3" id="to_div">
                            <label class="mb-2" for="to_date">{{ translate('End_Date') }}</label>
                            <input type="date" name="to" value="{{ $filters['to']?->format('Y-m-d') }}" id="to_date" class="form-control">
                        </div>
                        <div class="col-sm-6 col-md-3 d-flex gap-3">
                            <a href="{{ route('admin.transaction.wallet-bonus') }}" class="btn btn-secondary flex-grow-1">{{ translate('reset') }}</a>
                            <button type="submit" class="btn btn-primary flex-grow-1">{{ translate('filter') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if ($bonuses->total() > 0)
            <div class="d-flex flex-wrap gap-3 mt-3">
                @foreach ($totals as $total)
                    <div class="card card-body flex-grow-1">
                        <h2 class="h1 mb-1 k-num">{{ orderMoney(order: $total, amount: $total['bonus']) }}</h2>
                        <div class="text-dark">
                            {{ translate('wallet_bonus') }}
                            @if (count($totals) > 1)
                                ({{ orderCurrencyCode(order: $total) }})
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <x-k.data-view class="mt-3" :title="translate('total_transactions')" :count="$bonuses->total()"
                       searchName="search" :searchValue="$filters['search']"
                       :searchPlaceholder="translate('search_by_Name_or_Email_or_Phone')">

            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.wallet-bonus-pdf', request()->except('page')) }}">
                    <x-k.icon name="download" :size="15" /> <span class="text">{{ translate('download_PDF') }}</span>
                </a>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.wallet-bonus-export-excel', request()->except('page')) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
            </x-slot:actions>

            <table class="k-table">
                <thead>
                <tr>
                    <th>{{ translate('SL') }}</th>
                    <th>{{ translate('transaction_ID') }}</th>
                    <th>{{ translate('transaction_date') }}</th>
                    <th>{{ translate('Customer_Name') }}</th>
                    <th>{{ translate('payment_method') }}</th>
                    <th class="k-table__num">{{ translate('add_fund') }}</th>
                    <th class="k-table__num">{{ translate('bonus_amount') }}</th>
                    <th class="text-center">{{ translate('action') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($bonuses as $place => $bonus)
                    <tr>
                        <td><span class="k-num">{{ $bonuses->firstItem() + $place }}</span></td>
                        <td><span class="k-num">{{ $bonus->transaction_id }}</span></td>
                        <td><span class="k-num">{{ $bonus->created_at?->format('Y/m/d ' . config('timeformat')) }}</span></td>
                        <td>{{ $bonus->user ? $bonus->user->f_name . ' ' . $bonus->user->l_name : translate('not_found') }}</td>
                        <td>{{ $bonus->payment_method ? translateIfKnown(str_replace('_', ' ', $bonus->payment_method)) : '—' }}</td>
                        <td class="k-table__num"><span class="k-num">{{ walletMoney(movement: $bonus, amount: $bonus->credit) }}</span></td>
                        <td class="k-table__num"><span class="k-num">{{ walletBalanceMoney(movement: $bonus, amount: $bonus->admin_bonus) }}</span></td>
                        <td class="text-center">
                            @if (Helpers::module_permission_check('people'))
                                <a class="k-btn k-btn--secondary" title="{{ translate('transactions') }}" aria-label="{{ translate('transactions') }}"
                                   href="{{ route('admin.customer.wallet.report', ['customer_id' => $bonus->user_id]) }}">
                                    <x-k.icon name="eye" :size="15" />
                                </a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if ($bonuses->isEmpty())
                <x-k.empty icon="reports" :title="translate('no_wallet_bonus_was_given_in_this_period')" />
            @endif

            @if ($bonuses->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $bonuses->firstItem() }}–{{ $bonuses->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $bonuses->total() }}</span>
                    </span>
                    <div>{!! $bonuses->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
