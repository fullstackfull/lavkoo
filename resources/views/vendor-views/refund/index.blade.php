{{-- What came back to the shop: every return with the words of its customer, beside a candle that burns down while it waits for an answer. Expects $refundList, $searchValue, $status, $sorting, $counts and $longestWait (App\Services\Refund\RoadOfRefunds). --}}
@extends('layouts.vendor.app')

@section('title', translate('refund_list'))

@php
    use Illuminate\Support\Carbon;

    $refundStatus = request('status');
    $asked = array_filter(['search' => requestString('search'), 'from_date' => requestString('from_date'), 'to_date' => requestString('to_date')]);
    $list = static fn (array $with, ?string $place = null): string => route('vendor.refund.index', [$place ?? $refundStatus] + $with);
    $day = static fn (?string $date): string => $date && strtotime($date) ? dateForItsReaders($date, 'j F Y') : '…';
    $waited = static fn (mixed $since): int => (int) Carbon::parse($since)->startOfDay()->diffInDays(now()->startOfDay());
    $heads = [
        'pending' => translate('returns_that_wait_for_your_answer'), 'approved' => translate('returns_you_have_accepted'),
        'refunded' => translate('returns_whose_money_went_back'), 'rejected' => translate('returns_that_were_refused'),
    ];
    $names = [
        'pending' => translate('wait_for_your_answer'), 'approved' => translate('approved'),
        'refunded' => translate('money_given_back'), 'rejected' => translate('rejected'),
    ];
    $marks = ['approved' => 'check', 'refunded' => 'undo', 'rejected' => 'close'];
    $isNarrowed = isset($asked['from_date']) || isset($asked['to_date']);
@endphp

@section('content')
    <x-k.area name="returns" script />
    <x-k.area name="shop-day" script />
    <div class="content container-fluid k-backs">
        <x-k.page-header :title="$heads[$refundStatus] ?? translate('refund_request_list')">
            @if ($longestWait && $waited($longestWait) > 0)
                <x-slot:actions><p class="k-backs__longest">{{ translate('the_longest_wait') }}: <b><span class="k-num">{{ $waited($longestWait) }}</span> {{ countedWord(of: 'day', count: $waited($longestWait)) }}</b></p></x-slot:actions>
            @endif
        </x-k.page-header>

        <nav class="k-backs__places" aria-label="{{ translate('refund_requests') }}">
            @foreach(['pending', 'approved', 'refunded', 'rejected'] as $statusTab)
                <a href="{{ route('vendor.refund.index', [$statusTab, 'search' => request('search')]) }}" @if ($refundStatus === $statusTab) aria-current="page" @endif>
                    <b class="k-num">{{ number_format($counts[$statusTab]) }}</b> <span>{{ $names[$statusTab] }}</span>
                </a>
            @endforeach
        </nav>

        <x-k.data-view class="k-backs__view" searchName="search" :searchValue="$searchValue" :searchPlaceholder="translate('search_by_request_order_or_customer')">
            <x-slot:actions>
                <x-k.sort-by :order="$sorting" :names="['day' => translate('the_day_it_was_asked_for'), 'amount' => translate('amount')]" />
                <button type="button" class="k-btn k-btn--secondary" data-toggle="offcanvas" data-target="#PendingRefundRequestFilter">
                    <x-k.icon name="filter" :size="16" /> {{ translate('Filter') }}
                    @if ($isNarrowed)<span class="k-count k-num">1</span>@endif
                </button>
                <a class="k-btn k-btn--secondary"
                   href="{{route('vendor.refund.export',['status'=> request('status'),'search'=>request('search'), 'from_date' => request('from_date'), 'to_date' => request('to_date')])}}">
                    <x-k.icon name="download" :size="16" /> {{ translate('export') }}
                </a>
            </x-slot:actions>
            @if ($asked)
                <x-slot:filters>
                    @isset($asked['search'])
                        <x-k.chip :key="translate('search')" :without="$list(array_diff_key($asked, ['search' => 1]))">{{ $asked['search'] }}</x-k.chip>
                    @endisset
                    @if ($isNarrowed)
                        <x-k.chip :key="translate('asked_for')" :without="$list(array_intersect_key($asked, ['search' => 1]))">{{ $day($asked['from_date'] ?? null) }} – {{ $day($asked['to_date'] ?? null) }}</x-k.chip>
                    @endif
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <ul class="k-backs__all" data-k-rows>
                @foreach($refundList as $refund)
                    @php
                        $isProductUnavailable = $refund->product === null;
                        $productDetails = $refund?->orderDetails?->product_details ? json_decode($refund->orderDetails->product_details, true) : null;
                        $photographs = $refund->images_full_url ?? [];
                        $days = $waited($refund['created_at']);
                        $isOurs = $refund->change_by != 'admin';
                    @endphp
                    <li @class(['k-back', 'is-answered' => $refund['status'] != 'pending'])>
                        @if ($refund['status'] == 'pending')
                            <p class="k-back__wait" style="--k-burnt:{{ round(min(1, $days / 30), 2) }}">
                                <span class="k-candle" aria-hidden="true"><i></i></span>
                                @if ($days > 0)<span><b class="k-num">{{ number_format($days) }}</b> <small>{{ countedWord(of: 'day', count: $days) }}</small></span>@else<span><small>{{ translate('came_today') }}</small></span>@endif
                            </p>
                        @else
                            <span class="k-back__mark is-{{ $refund['status'] }}" aria-hidden="true"><x-k.icon :name="$marks[$refund['status']] ?? 'info'" :size="20" :directional="$refund['status'] === 'refunded'" /></span>
                        @endif

                        <span @class(['k-back__seen', 'is-print' => $photographs, 'is-gone' => $isProductUnavailable && !$photographs])>
                            <img src="{{ $photographs ? getStorageImages(path: $photographs[0], type: 'backend-basic') : getStorageImages(path: $isProductUnavailable ? '' : $refund->product->thumbnail_full_url, type: 'backend-product') }}" alt="{{ $photographs ? translate('photographs_from_the_customer') : '' }}" loading="lazy">
                            @if (count($photographs) > 1)<b class="k-num" dir="ltr">+{{ count($photographs) - 1 }}</b>@endif
                        </span>

                        <div class="k-back__said">
                            <a class="k-back__words" href="{{route('vendor.refund.details',['id'=>$refund['id']])}}" aria-label="{{ translate('refund_request') }} {{ $refund['id'] }}: {{ $refund->refund_reason }}"><q dir="auto"><bdi>{{ $refund->refund_reason }}</bdi></q></a>
                            <p class="k-back__what">
                                @if (!$isProductUnavailable)
                                    <a @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$refund->product->id]) }}" @endif><bdi>{{ $refund->product->nameForItsReader() }}</bdi></a>
                                @else
                                    <span class="is-gone" data-k-tip="{{ translate('Product_has_been_deleted') }}"><bdi>{{ $productDetails['name'] ?? translate('product_name_not_found') }}</bdi></span>
                                @endif
                                <span class="k-num" dir="ltr">× {{ $refund?->quantity ?? $refund?->orderDetails?->qty ?? 0 }}</span>
                            </p>
                            <p class="k-back__who">
                                @if ($refund->customer !=null)
                                    <b><bdi>{{$refund->customer->f_name.' '.$refund->customer->l_name}}</bdi></b>
                                    <bdi class="k-num" dir="ltr">{{ $refund->customer->phone ?: $refund->customer->email }}</bdi>
                                @else
                                    <b>{{translate('Customer_not_found!')}}</b>
                                @endif
                                <span>{{ translate('order') }} <a class="k-num" href="{{route('vendor.orders.details',[$refund->order_id])}}">{{$refund->order_id}}</a></span>
                                <time datetime="{{ $refund['created_at'] }}">{{ dateForItsReaders($refund['created_at'], 'j M Y') }}</time>
                            </p>
                        </div>

                        <strong class="k-back__sum k-num">{{ orderMoney(order: $refund, amount: $refund->amount) }}</strong>

                        <div class="k-back__do">
                            @if($refund['status'] != 'refunded')
                                @if (!$isOurs)
                                    <span class="k-back__theirs">{{ translate('the_platform_decided') }}</span>
                                @else
                                    @if($refund['status'] != 'approved')
                                        @if ($refund['approved_count'] < 2)
                                            <button class="k-btn {{ $refund['status'] == 'pending' ? 'k-btn--primary' : 'k-btn--secondary' }}" type="button" data-toggle="modal" data-target="#approveModal-{{$refund['id']}}">{{ translate('accept') }}</button>
                                        @endif
                                    @endif
                                    @if($refund['status'] != 'rejected')
                                        @if ($refund['denied_count'] < 2)
                                            <button class="k-btn k-btn--secondary is-refuse" type="button" data-toggle="modal" data-target="#rejectModal-{{$refund['id']}}">{{ translate('reject') }}</button>
                                        @endif
                                    @endif
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            @if(count($refundList)==0)
                <x-k.empty :scene="$asked ? 'search_none' : ($refundStatus === 'pending' ? 'candle_out' : 'parcel')"
                           :title="$asked ? translate('no_return_matches_what_you_asked') : ($refundStatus === 'pending' ? translate('nothing_waits_for_your_answer') : translate('no_return_stands_here'))"
                           :text="!$asked && $refundStatus === 'pending' ? translate('every_customer_has_heard_from_you') : null">
                    @if ($asked)
                        <x-slot:action><a class="k-btn k-btn--secondary" href="{{ $list([]) }}">{{ translate('clear_all') }}</a></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($refundList->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $refundList->firstItem() }}–{{ $refundList->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $refundList->total() }}</span>
                    </span>
                    <div>{!! $refundList->appends(request()->except('page'))->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @include('vendor-views.refund.partials._filter-offcanvas')
    @if(count($refundList ?? []) > 0)
        @foreach($refundList as $refund)
            @continue($refund['status'] == 'refunded' || $refund->change_by == 'admin')
            @include('vendor-views.refund.partials._approval-modal')
            @include('vendor-views.refund.partials._reject-modal')
        @endforeach
    @endif
@endsection
