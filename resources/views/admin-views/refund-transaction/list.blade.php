@extends('layouts.admin.app')
@section('title', translate('refund_transactions'))

@php
    use App\Services\Reports\MoneyOnThePage;
    use App\Services\Storefront\StorefrontChoice;

    $ways = ['all' => translate('all'), 'cash' => translate('cash'), 'digitally_paid' => translate('digitally_paid'), 'customer_wallet' => translate('customer_wallet')];
    $ways += collect($flowedBack['ways'])->keys()->filter()->mapWithKeys(static fn (string $way): array => [$way => translateIfKnown(str_replace('_', ' ', $way))])->all();
    $chosen = isset($ways[$paymentMethod]) ? $paymentMethod : 'all';
    $isNarrowed = $chosen !== 'all' || filled($searchValue);
    $list = static fn (string $way): string => route('admin.report.transaction.refund-transaction-list', array_filter(['searchValue' => $searchValue, 'payment_method' => $way === 'all' ? null : $way]));
    $asked = ['payment_method' => $paymentMethod, 'searchValue' => $searchValue];
    $paidBy = ['admin' => translate('the_platform'), 'seller' => translate('vendor')];
@endphp

@section('content')
    <x-k.area name="returns" />
    <div class="content container-fluid k-returns k-repaid">
        <x-k.page-header :title="translate('what_went_back_to_the_customers')">
            <x-slot:actions>@include('admin-views.report.transaction-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <div class="k-repaid__book">
            <aside class="k-repaid__sums" aria-label="{{ translate('how_much_went_back_in_each_currency') }}">
                @foreach ($flowedBack['blocks'] as $block)
                    @php($markets = array_filter(MoneyOnThePage::countriesOf(countedIn: $block), StorefrontChoice::isTold(...)))
                    <section>
                        <h2>@forelse ($markets as $market)<span><x-k.flag :market="$market" /> {{ StorefrontChoice::nameOf(country: $market) }}</span>@empty{{ orderCurrencyCode(order: $block) }}@endforelse</h2>
                        <strong class="k-num">{{ orderMoney(order: $block, amount: $block['amount']) }}</strong>
                        <p>{{ translate('refunds_paid') }}: <b class="k-num">{{ number_format($block['refunds']) }}</b></p>
                        <ol>
                            @foreach ($block['months'] as $month)
                                <li style="--k-share:{{ $month['share'] }}" @class(['is-nothing' => $month['share'] <= 0])
                                    data-k-tip="{{ dateForItsReaders($month['month'], 'F Y') }}: {{ orderMoney(order: $block, amount: $month['amount']) }}"><span class="visually-hidden">{{ dateForItsReaders($month['month'], 'F Y') }}: {{ orderMoney(order: $block, amount: $month['amount']) }}</span></li>
                            @endforeach
                        </ol>
                    </section>
                @endforeach
                <p class="k-repaid__span"><span>{{ dateForItsReaders($flowedBack['blocks'][0]['months'][0]['month'], 'F Y') }}</span> <span>{{ translate('this_month') }}</span></p>
            </aside>

            <x-k.data-view class="k-repaid__lines" searchName="searchValue" :searchValue="$searchValue" :searchPlaceholder="translate('search_by_order_refund_or_product')">
                <x-slot:actions>
                    <a class="k-round" href="{{ route('admin.report.transaction.refund-transaction-summary-pdf', $asked) }}" aria-label="{{ translate('download_PDF') }}" data-k-tip="{{ translate('download_PDF') }}"><x-k.icon name="file" :size="17" /></a>
                    <a class="k-btn k-btn--secondary" href="{{ route('admin.report.transaction.refund-transaction-export', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
                </x-slot:actions>
                <x-slot:filters>
                    <nav class="k-repaid__ways" aria-label="{{ translate('payment_method') }}">
                        @foreach ($ways as $way => $name)
                            <a href="{{ $list($way) }}" @if ($way === $chosen) aria-current="page" @endif>{{ $name }} <span class="k-num">{{ number_format($way === 'all' ? array_sum($flowedBack['ways']) : $flowedBack['ways'][$way] ?? 0) }}</span></a>
                        @endforeach
                    </nav>
                </x-slot:filters>

                <div data-k-rows>
                    @foreach ($refundTransactions->getCollection()->groupBy(static fn ($paid): string => (string) $paid->created_at?->format('Y-m-d')) as $day => $paidThatDay)
                        <section class="k-repaid__day">
                            <h3>@if ($day)<time datetime="{{ $day }}"><b class="k-num">{{ (int) substr($day, 8) }}</b> {{ dateForItsReaders($day, 'F') }} <small class="k-num">{{ substr($day, 0, 4) }}</small></time>@endif</h3>
                            <ul>
                                @foreach ($paidThatDay as $refund_transaction)
                                    <li>
                                        @if($refund_transaction?->orderDetails?->product)
                                            <a class="k-repaid__goods" href="{{route('admin.products.view', ['addedBy'=>($refund_transaction?->orderDetails?->product->added_by =='seller'?'vendor' : 'in-house'),'id'=>$refund_transaction?->orderDetails?->product->id])}}">
                                                <img src="{{ getStorageImages(path: $refund_transaction?->orderDetails?->product->thumbnail_full_url,type: 'backend-product')}}" alt="" width="46" height="46" loading="lazy">
                                                <bdi>{{ $refund_transaction->orderDetails->product->name }}</bdi>
                                            </a>
                                        @else
                                            <span class="k-repaid__goods"><span class="k-round" aria-hidden="true"><x-k.icon name="box" :size="17" /></span> {{ translate('Product_has_been_deleted') }}</span>
                                        @endif
                                        <strong class="k-num">{{orderMoney(order: $refund_transaction, amount: $refund_transaction->amount)}}</strong>
                                        <p>
                                            @if ($refund_transaction->refund_id)
                                                <span>{{ translate('refund_request') }} <a class="k-num" href="{{route('admin.refund-section.refund.details',['id'=>$refund_transaction['refund_id']])}}">{{$refund_transaction->refund_id}}</a></span>
                                            @endif
                                            <span>{{ translate('order') }} <a class="k-num" href="{{route('admin.orders.details',['id'=>$refund_transaction->order_id])}}">{{$refund_transaction->order_id}}</a></span>
                                            <span class="k-repaid__shop"><x-k.icon name="store" :size="14" />
                                                @if($refund_transaction?->order?->seller_is == 'seller' && $refund_transaction?->order?->seller)
                                                    <a href="{{ route('admin.vendors.view', ['id' => $refund_transaction->order->seller->id]) }}"><bdi>{{ $refund_transaction->order->seller->shop?->name }}</bdi></a>
                                                @else
                                                    {{translate('inhouse')}}
                                                @endif
                                            </span>
                                        </p>
                                        <p class="k-repaid__how">
                                            <span>{{ translateIfKnown(str_replace('_',' ',$refund_transaction->payment_method)) }}</span>
                                            <span>{{ translate('paid_by') }}: {{ $paidBy[$refund_transaction->paid_by] ?? translateIfKnown($refund_transaction->paid_by) }}</span>
                                            <span @class(['is-paid' => $refund_transaction->payment_status === 'paid'])>{{ translateIfKnown(str_replace('_',' ',$refund_transaction->payment_status)) }}</span>
                                            @if ($refund_transaction->transaction_type !== 'Refund')<span>{{ translateIfKnown(str_replace('_',' ',$refund_transaction->transaction_type)) }}</span>@endif
                                        </p>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                </div>

                @if(count($refundTransactions)==0)
                    <x-k.empty :scene="$isNarrowed ? 'search_none' : 'receipt'" :title="$isNarrowed ? translate('no_refund_matches_what_you_asked') : translate('no_money_went_back_yet')">
                        @if ($isNarrowed)
                            <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.report.transaction.refund-transaction-list') }}">{{ translate('clear_all') }}</a></x-slot:action>
                        @endif
                    </x-k.empty>
                @endif

                @if ($refundTransactions->total() > 0)
                    <x-slot:pager>
                        <span class="k-pager__info">
                            {{ translate('showing') }}
                            <span class="k-num">{{ $refundTransactions->firstItem() }}–{{ $refundTransactions->lastItem() }}</span>
                            {{ translate('of') }} <span class="k-num">{{ $refundTransactions->total() }}</span>
                        </span>
                        <div>{!! $refundTransactions->appends(request()->except('page'))->links() !!}</div>
                    </x-slot:pager>
                @endif
            </x-k.data-view>
        </div>
    </div>
@endsection
