@extends('layouts.admin.app')

@section('title', translate('Refund_Requests'))

@php
    use App\Services\Refund\RoadOfRefunds;
    use App\Services\Refund\SecondLookAtARefusal;

    $list = static fn (array $asked, ?string $part = null): string => route('admin.refund-section.refund.list', ['status' => $part ?? $status] + $asked);
    $asked = array_filter([
        'searchValue' => requestString('searchValue'), 'type' => in_array(request('type'), ['admin', 'seller'], true) ? request('type') : null,
        'from_date' => requestString('from_date'), 'to_date' => requestString('to_date'),
    ]);
    $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));
    $names = [
        'pending' => translate('refund_was_asked_for'), 'approved' => translate('approved'),
        'refunded' => translate('money_given_back'), 'rejected' => translate('rejected'),
    ];
    $heads = [
        'pending' => translate('refunds_that_wait_for_your_word'), 'approved' => translate('refunds_whose_money_still_has_to_go_back'),
        'refunded' => translate('refunds_that_were_given_back'), 'rejected' => translate('refunds_that_were_refused'),
    ];
    $counts = app(RoadOfRefunds::class)->counts();
    $steps = $exits = [];
    $looks = SecondLookAtARefusal::isOffered() ? SecondLookAtARefusal::waiting() : 0;
    $looksOnly = request()->boolean('second_look');
    $day = static fn (?string $date): string => $date && strtotime($date) ? dateForItsReaders($date, 'j F Y') : '…';
    $applied = array_filter([
        'searchValue' => isset($asked['searchValue']) ? [translate('search'), $asked['searchValue'], ['searchValue']] : null,
        'type' => isset($asked['type']) ? [translate('sold_by'), $asked['type'] === 'admin' ? translate('the_platform') : translate('vendors'), ['type']] : null,
        'period' => isset($asked['from_date']) || isset($asked['to_date']) ? [translate('asked_for'), $day($asked['from_date'] ?? null) . ' – ' . $day($asked['to_date'] ?? null), ['from_date', 'to_date']] : null,
    ]);
@endphp
@foreach(['pending', 'approved', 'refunded', 'rejected'] as $statusTab)
    @php
        $stop = ['key' => $statusTab, 'label' => $names[$statusTab], 'count' => $counts[$statusTab], 'href' => $list($asked, $statusTab)];
        $statusTab === 'rejected' ? $exits[] = $stop + ['after' => 0] : $steps[] = $stop;
    @endphp
@endforeach

@section('content')
    <x-k.area name="returns" script />
    <div class="content container-fluid k-returns">
        <x-k.page-header :title="$heads[$status] ?? translate('Refund_Requests')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary"
                   href="{{ route('admin.refund-section.refund.export', ['status' => $status] + $asked) }}">
                    <x-k.icon name="download" :size="16" /> {{ translate('export') }}
                </a>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.journey class="k-returns__way" from="door" :at="$status" :steps="$steps" :exits="$exits" aria-label="{{ translate('where_the_return_stands') }}" />

        @if ($looks)
            <p class="k-returns__looks">
                <x-k.icon name="info" :size="18" /> {{ translate('customers_who_ask_for_a_second_look') }}: <b class="k-num">{{ $looks }}</b>
                <a class="k-btn k-btn--secondary k-btn--sm" href="{{ $looksOnly ? $list($without('second_look')) : route('admin.refund-section.refund.list', ['status' => 'pending', 'second_look' => 1]) }}">{{ $looksOnly ? translate('show_all') : translate('show_them') }}</a>
            </p>
        @endif

        <x-k.data-view class="k-returns__view" searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_request_order_or_customer')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="offcanvas" data-bs-target="#PendingRefundRequestFilter">
                    <x-k.icon name="filter" :size="16" /> {{ translate('Filter') }}
                    @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
                </button>
            </x-slot:actions>
            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as [$label, $said, $gone])
                        <x-k.chip :key="$label" :without="$list($without(...$gone))">{{ $said }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <ul class="k-claims" data-k-rows>
                @foreach($refundList as $refund)
                    @php
                        $written = $refund?->orderDetails?->product_details ? json_decode($refund->orderDetails->product_details, true) : null;
                        $photographs = $refund->images_full_url ?? [];
                        $goods = getStorageImages(path: $refund?->product?->thumbnail_full_url, type: 'backend-product');
                    @endphp
                    <li class="k-claim" data-k-row="{{ $refund->id }}" data-k-side="{{ route('admin.refund-section.refund.quick-view', ['id' => $refund['id']]) }}"
                        data-k-side-page="{{ route('admin.refund-section.refund.details', ['id' => $refund['id']]) }}"
                        data-k-side-title="{{ translate('refund_request') }} {{ $refund->id }}" data-k-side-name="{{ $refund->id }}">
                        @if ($photographs)
                            <span class="k-claim__print"><img src="{{ getStorageImages(path: $photographs[0], type: 'backend-basic') }}" alt="{{ translate('photograph') }}" loading="lazy" data-k-flies>@if (count($photographs) > 1)<b class="k-num" dir="ltr">+{{ count($photographs) - 1 }}</b>@endif</span>
                        @else
                            <span class="k-claim__print is-of-the-shop"><img src="{{ $goods }}" alt="" loading="lazy" data-k-flies></span>
                        @endif

                        <div class="k-claim__said">
                            <q dir="auto"><bdi>{{ $refund->refund_reason }}</bdi></q>
                            <p @class(['is-gone' => $refund->product === null])>
                                @if($refund->product !== null)
                                    <a href="{{ route('admin.products.view',['addedBy'=>($refund->product->added_by =='seller'?'vendor' : 'in-house'), 'id'=>$refund->product->id]) }}" dir="auto">{{ $refund->product->nameForItsReader() }}</a>
                                @else
                                    <bdi dir="auto" data-k-tip="{{ translate('Product_has_been_deleted') }}">{{ $written['name'] ?? translate('product_name_not_found') }}</bdi>
                                @endif
                                <span class="k-num" dir="ltr">× {{ $refund?->quantity ?? $refund?->orderDetails?->qty ?? 1 }}</span>
                            </p>
                        </div>

                        <div class="k-claim__who">
                            @if ($refund->customer !=null)
                                <a href="{{route('admin.customer.view', [$refund->customer->id]) }}"><bdi>{{ $refund->customer->f_name. ' '. $refund->customer->l_name}}</bdi></a>
                                <small><bdi>{{ $refund?->customer?->phone ?: $refund->customer['email'] }}</bdi></small>
                            @else
                                <b>{{ translate('Customer_not_found!') }}</b>
                            @endif
                        </div>

                        <div class="k-claim__when">
                            <a class="k-num" href="{{route('admin.refund-section.refund.details', ['id' => $refund['id']]) }}" aria-label="{{ translate('refund_request') }} {{ $refund->id }}">{{ $refund->id}}</a>
                            <time datetime="{{ $refund['created_at'] }}" title="{{ dateForItsReaders($refund['created_at'], 'l j F Y, g:i A') }}">{{ dateForItsReaders($refund['created_at'], 'j M Y') }}</time>
                            <small>{{ translate('order') }} <a class="k-num" href="{{route('admin.orders.details',['id'=>$refund->order_id]) }}">{{ $refund->order_id }}</a></small>
                        </div>

                        <strong class="k-claim__sum k-num">{{ orderMoney(order: $refund, amount: $refund->amount) }}</strong>

                        <div class="k-claim__do">
                            @if($refund['status'] != 'refunded')
                                <button type="button" class="k-round k-round--lamp" data-bs-toggle="modal" data-bs-target="#refundModal-{{$refund['id']}}"
                                        aria-label="{{ $refund['status'] != 'approved' ? translate('Approve_&_Refund') : translate('refund') }}" data-k-tip="{{ $refund['status'] != 'approved' ? translate('Approve_&_Refund') : translate('refund') }}"><x-k.icon name="undo" :size="17" directional /></button>
                                @if($refund['status'] != 'approved')
                                    <button type="button" class="k-round" data-bs-toggle="modal" data-bs-target="#approveModal-{{$refund['id']}}" aria-label="{{ translate('approve') }}" data-k-tip="{{ translate('approve') }}"><x-k.icon name="check" :size="17" /></button>
                                @endif
                                @if($refund['status'] != 'rejected')
                                    <button type="button" class="k-round is-refuse" data-bs-toggle="modal" data-bs-target="#rejectModal-{{$refund['id']}}" aria-label="{{ translate('reject') }}" data-k-tip="{{ translate('reject') }}"><x-k.icon name="close" :size="16" /></button>
                                @endif
                            @endif
                            <a class="k-round" href="{{route('admin.refund-section.refund.details',['id'=>$refund['id']]) }}" data-k-side-open aria-controls="k-side" aria-expanded="false" aria-label="{{ translate('view') }}" data-k-tip="{{ translate('view') }}"><x-k.icon name="eye" :size="17" /></a>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if(count($refundList) == 0)
                <x-k.empty :scene="$applied ? 'search_none' : 'parcel'" :title="$applied ? translate('no_refund_request_matches_what_you_asked') : translate('no_refund_request_stands_here')">
                    @if ($applied)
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

    @include('admin-views.refund.partials._filter-offcanvas')

    @if(count($refundList ?? []) > 0)
        @foreach($refundList as $refund)
            @continue($refund['status'] == 'refunded')
            @include('admin-views.refund.partials._approval-modal', ['refund' => $refund])
            @include('admin-views.refund.partials._reject-modal', ['refund' => $refund])
            @include('admin-views.refund.partials._refund-modal', ['refund' => $refund, 'walletStatus' => $walletStatus, 'walletAddRefund' => $walletAddRefund])
        @endforeach
    @endif
@endsection
