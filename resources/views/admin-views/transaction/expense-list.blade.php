@extends('layouts.admin.app')
@section('title', translate('expense_transaction'))

@section('content')
    <div class="content container-fluid ">
        <div class="mb-4">
            <h1 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                {{ translate('transaction_report') }}
            </h1>
        </div>

        @include('admin-views.report.transaction-report-inline-menu')

        <div class="card k-report-filter">
            <div class="card-body">
                <form action="#" id="form-data" method="GET">
                    <h3 class="mb-3">{{ translate('filter_Data') }}</h3>
                    <div class="row g-3 align-items-end">
                        <div class="col-sm-6 col-md-3">
                            <label class="mb-2">{{ translate('select_Date') }}</label>
                            <div class="select-wrapper">
                                <select class="form-select" name="date_type" id="date_type">
                                    <option
                                        value="this_year" {{ $date_type == 'this_year'? 'selected' : '' }}>{{ translate('this_year') }}</option>
                                    <option
                                        value="this_month" {{ $date_type == 'this_month'? 'selected' : '' }}>{{ translate('this_month') }}</option>
                                    <option
                                        value="this_week" {{ $date_type == 'this_week'? 'selected' : '' }}>{{ translate('this_week') }}</option>
                                    <option
                                        value="today" {{ $date_type == 'today'? 'selected' : '' }}>{{ translate('today') }}</option>
                                    <option
                                        value="custom_date" {{ $date_type == 'custom_date'? 'selected' : '' }}>{{ translate('custom_date') }}</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3" id="from_div">
                            <div>
                                <label class="mb-2">{{ translate('Start_Date') }}</label>
                                <input type="date" name="from" value="{{ $from}}" id="from_date"
                                       class="form-control __form-control">
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3" id="to_div">
                            <div>
                                <label class="mb-2">{{ translate('End_Date') }}</label>
                                <input type="date" value="{{ $to}}" name="to" id="to_date"
                                       class="form-control __form-control">
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <button type="submit" class="btn btn-primary w-100" id="formUrlChange"
                                    data-action="{{ url()->current() }}">
                                {{ translate('filter') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="k-report">
            <div class="k-report__figures">
                <div class="card card-body">
                    <div class="d-flex align-items-center gap-3">
                        <img width="35" src="{{dynamicAsset(path: 'public/assets/back-end/img/expense.svg') }}" alt="">
                        <div class="info">
                            @foreach($expenseBlocks as $block)<h4 class="subtitle h1">
                                {{ orderMoney(order: $block, amount: $block['totals']['total_expense']) }}
                            </h4>@if(count($expenseBlocks) > 1)<div class="fs-12 text-muted">{{ orderCurrencyCode(order: $block) }}</div>@endif

                            @endforeach<h5 class="subtext">
                                <span>{{ translate('total_Expense') }}</span>
                                <span class="ms-2" data-bs-toggle="tooltip"
                                      data-bs-title="{{ translate('free_delivery') }}, {{ translate('Referral_Discount') }}, {{ translate('coupon_discount_will_be_shown_here') }}">
                                    <i class="fi fi-rr-info"></i>
                                </span>
                            </h5>
                        </div>
                    </div>
                </div>
                <div class="card card-body">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{dynamicAsset(path: 'public/assets/back-end/img/free-delivery.svg') }}" alt="">
                        <div class="info">
                            @foreach($expenseBlocks as $block)<h4 class="subtitle h1">{{ orderMoney(order: $block, amount: $block['totals']['free_delivery']) }}</h4>@if(count($expenseBlocks) > 1)<div class="fs-12 text-muted">{{ orderCurrencyCode(order: $block) }}</div>@endif

                            @endforeach<h5 class="subtext">{{ translate('free_Delivery') }}</h5>
                        </div>
                    </div>
                </div>
                <div class="card card-body">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{dynamicAsset(path: 'public/assets/back-end/img/coupon-discount.svg') }}" alt="">
                        <div class="info">
                            @foreach($expenseBlocks as $block)<h4 class="subtitle h1">{{ orderMoney(order: $block, amount: $block['totals']['coupon_discount']) }}</h4>@if(count($expenseBlocks) > 1)<div class="fs-12 text-muted">{{ orderCurrencyCode(order: $block) }}</div>@endif

                            @endforeach<h5 class="subtext">
                                <span>{{ translate('coupon_Discount') }}</span>
                                <span class="ms-2" data-bs-toggle="tooltip"
                                      data-bs-title="{{ translate('discount_on_purchase_and_first_delivery_coupon_amount_will_be_shown_here') }}">
                                    <i class="fi fi-rr-info"></i>
                                </span>
                            </h5>
                        </div>
                    </div>
                </div>

                <div class="card card-body">
                    <div class="d-flex align-items-center gap-3">
                        <img src="{{ dynamicAsset(path: 'public/assets/back-end/img/coupon-discount.svg') }}" alt="">
                        <div class="info">
                            @foreach($expenseBlocks as $block)<h4 class="subtitle h1">
                                {{ orderMoney(order: $block, amount: $block['totals']['referral_discount']) }}
                            </h4>@if(count($expenseBlocks) > 1)<div class="fs-12 text-muted">{{ orderCurrencyCode(order: $block) }}</div>@endif

                            @endforeach<h5 class="subtext">
                                <span>{{ translate('referral_Discount') }}</span>
                                <span class="ms-2" data-bs-toggle="tooltip"
                                      data-bs-title="{{ translate('discount_on_Referral_reward_amount_will_be_shown_here') }}">
                                    <i class="fi fi-rr-info"></i>
                                </span>
                            </h5>
                        </div>
                    </div>
                </div>
                @if(collect($expenseBlocks)->contains(fn ($block) => $block['totals']['set_discount'] > 0))
                    <div class="card card-body">
                        <div class="d-flex align-items-center gap-3">
                            <img src="{{ dynamicAsset(path: 'public/assets/back-end/img/coupon-discount.svg') }}" alt="">
                            <div class="info">
                                @foreach($expenseBlocks as $block)<h4 class="subtitle h1">{{ orderMoney(order: $block, amount: $block['totals']['set_discount']) }}</h4>@if(count($expenseBlocks) > 1)<div class="fs-12 text-muted">{{ orderCurrencyCode(order: $block) }}</div>@endif

                                @endforeach<h5 class="subtext">{{ translate('set_discount') }}</h5>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
            @foreach($expenseTransactionChart['discount_amount'] as $amount)
                @php($amountArray[] = usdToDefaultCurrency(amount: $amount))
            @endforeach

            <div class="k-report__chart">
                @include('layouts.admin.partials._apexcharts',[
                    'title' => 'expense_Statistics',
                    'statisticsValue' => $amountArray,
                    'label' => array_keys($expenseTransactionChart['discount_amount']),
                    'statisticsTitle' => 'total_expense_amount'
                ])
            </div>
        </div>

        <x-k.data-view :title="translate('total_Transactions')" :count="$expenseTransactionsTable->total()"
                       searchName="search" :searchValue="$search"
                       :searchPlaceholder="translate('search_by_Order_ID_or_Transaction_ID')">

            <x-slot:actions>
                <a class="k-btn k-btn--secondary"
                   href="{{ route('admin.transaction.expense-transaction-summary-pdf', ['search'=>request('search'),'date_type'=>request('date_type'), 'from'=>request('from'), 'to'=>request('to')]) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('download_PDF') }}
                </a>
                <a class="k-btn k-btn--secondary"
                   href="{{ route('admin.transaction.expense-transaction-export-excel', ['search'=>request('search'), 'date_type'=>request('date_type'), 'from'=>request('from'), 'to'=>request('to')]) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
            </x-slot:actions>

            <table class="k-table">
                <thead>
                <tr>
                    <th>{{ translate('SL') }}</th>
                    <th>{{ translate('XID') }}</th>
                    <th>{{ translate('transaction_Date') }}</th>
                    <th>{{ translate('order_ID') }}</th>
                    <th class="k-table__num">{{ translate('expense_Amount') }}</th>
                    <th>{{ translate('expense_Type') }}</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @php($whoBore = app(\App\Services\DiscountShares\WhoBoreTheDiscounts::class))
                @foreach($expenseTransactionsTable as $key => $transaction)
                    @php($borne = $whoBore->asReported(order: $transaction))
                    <tr>
                        <td><span class="k-num">{{ $expenseTransactionsTable->firstItem()+$key }}</span></td>
                        <td><span class="k-num">{{ $transaction->orderTransaction->transaction_id }}</span></td>
                        <td><span class="k-num">{{ date_format($transaction->updated_at, 'd F Y h:i:s a') }}</span></td>
                        <td>
                            <a class="title-color"
                               href="{{ route('admin.orders.details', ['id' => $transaction->id]) }}">
                                {{ $transaction->id }}
                            </a>
                        </td>
                        <td class="k-table__num">
                            <span class="k-num">{{ orderMoney(order: $transaction, amount: ($transaction?->refer_and_earn_discount ?? 0) + $whoBore->borneBy(order: $transaction, party: 'platform') + ($transaction->free_delivery_bearer == 'admin' ? $transaction->extra_discount : 0)) }}</span>
                        </td>
                        <td>
                            <div class="d-flex flex-column gap-1">
                                @if ($transaction->coupon_discount_bearer == 'inhouse' || $borne['coupon']['platform'] > 0 || ($transaction->coupon_discount_bearer == 'seller' && $transaction->seller_is == 'admin'))
                                    @if (isset($transaction->coupon->coupon_type))
                                        @if ($transaction->coupon->coupon_type == 'free_delivery')
                                            <div>{{ translate('Free_Delivery_Promotion') }}</div>
                                        @else
                                            <div>{{ ucwords(translateIfKnown(str_replace('_', ' ', ($transaction->coupon->coupon_type)))) }}</div>
                                        @endif
                                    @elseif(!is_null($transaction->coupon_code) && $transaction?->coupon_code != 0)
                                        <div>{{ translate('Coupon_Discount') }}</div>
                                    @endif
                                @endif
                                @if ($borne['set']['platform'] > 0)
                                    <div>{{ translate('set_discount') }}</div>
                                @endif
                                @if ($transaction->free_delivery_bearer == 'admin')
                                    <div>{{ ucwords(translateIfKnown(str_replace('_', ' ', $transaction->extra_discount_type))) }}</div>
                                @endif
                                @if($transaction?->refer_and_earn_discount > 0)
                                    <div>{{ translate('Referral_Discount') }}</div>
                                @endif
                            </div>
                        </td>
                        <td>
                            <div class="k-table__actions">
                                <a href="{{ route('admin.transaction.pdf-order-wise-expense-transaction', ['id'=>$transaction->id]) }}"
                                   class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('download_PDF') }}">
                                    <x-k.icon name="download" :size="15" />
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if(count($expenseTransactionsTable) == 0)
                <x-k.empty icon="reports" :title="translate('no_data_found')" />
            @endif

            @if ($expenseTransactionsTable->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $expenseTransactionsTable->firstItem() }}–{{ $expenseTransactionsTable->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $expenseTransactionsTable->total() }}</span>
                    </span>
                    <div>{!! $expenseTransactionsTable->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/new/back-end/js/apexcharts.js') }}"></script>
    <script src="{{dynamicAsset(path: 'public/assets/new/back-end/js/apexcharts-data-show.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/admin/expense-report.js') }}"></script>
@endpush
