@extends('layouts.admin.app')

@section('title', translate('Withdraw_Request'))

@section('content')
    @php
        $asked = in_array(request('approved'), ['pending', 'approved', 'denied'], true) ? request('approved') : 'all';
        $search = requestString('searchValue');
        $waiting = $withdrawRequests->getCollection()->where('approved', 0);
        $decided = $withdrawRequests->getCollection()->where('approved', '!=', 0);
        $now = now();
        $longest = max(1, $waiting->max(fn ($request) => $request->created_at?->diffInMinutes($now)) ?? 1);
        $kinds = ['all' => translate('all'), 'pending' => translate('pending'), 'approved' => translate('approved'), 'denied' => translate('denied')];
    @endphp
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate($stacks->isEmpty() ? 'nobody_waits_for_money' : 'who_waits_for_money')" :subtitle="$stacks->isEmpty() ? translate('every_request_of_the_shops_is_answered') : null" />
        @if ($stacks->isNotEmpty())
            @include('admin-views.vendor.partials._stacks')
        @endif

        <div class="k-payouts__ask">
            <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                @foreach ($kinds as $kind => $name)
                    <a href="{{ route('admin.vendors.withdraw_list', array_filter(['approved' => $kind === 'all' ? null : $kind, 'searchValue' => $search])) }}" @if ($asked === $kind) aria-current="page" @endif>{{ $name }}</a>
                @endforeach
            </nav>
            <form action="{{ url()->current() }}" method="get" class="k-search" role="search">
                @if ($asked !== 'all')<input type="hidden" name="approved" value="{{ $asked }}">@endif
                <x-k.icon name="search" :size="15" />
                <input type="search" name="searchValue" class="k-input" value="{{ $search }}" placeholder="{{ translate('search_by_Name_or_Shop') }}" aria-label="{{ translate('search_by_Name_or_Shop') }}">
            </form>
            <x-k.button variant="secondary" icon="download" :href="route('admin.vendors.withdraw-list-export-excel', array_filter(['approved' => $asked, 'searchValue' => $search], fn (?string $said): bool => $said !== null && $said !== ''))">{{ translate('export') }}</x-k.button>
        </div>

        @if ($waiting->isNotEmpty())
            <section aria-label="{{ translate('requests_waiting') }}">
                <p class="k-quiet">{{ translate('whoever_asked_first_stands_first') }}</p>
                <ol class="k-cheques">
                    @foreach ($waiting as $withdrawRequest)
                        <li class="k-cheques__one">
                            @if ($withdrawRequest->created_at)
                                <p class="k-cheques__wait" style="--k-waited:{{ round($withdrawRequest->created_at->diffInMinutes($now) / $longest, 3) }}"><x-k.icon name="hourglass" :size="15" /><span class="visually-hidden">{{ translate('request_time') }}: </span><time datetime="{{ $withdrawRequest->created_at->toIso8601String() }}" title="{{ $withdrawRequest->created_at }}">{{ $withdrawRequest->created_at->diffForHumans() }}</time></p>
                            @endif
                            @include('admin-views.vendor.partials._cheque', ['request' => $withdrawRequest, 'sum' => $requestMoney[$withdrawRequest['id']]->written(amount: $withdrawRequest['amount'])])
                            @if (isset($withdrawRequest->seller))
                                <a class="k-cheques__open" href="{{route('admin.vendors.withdraw_view', ['withdrawId' => $withdrawRequest['id'], 'vendorId'=>$withdrawRequest->seller['id']])}}" aria-label="{{ translate('open_the_cheque') }} {{ $withdrawRequest['id'] }}"></a>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($decided->isNotEmpty())
            <section class="k-payouts__done" aria-labelledby="k-payouts-done">
                <h2 class="k-title" id="k-payouts-done">{{ translate('already_decided') }}</h2>
                <div class="k-table-wrap"><table class="k-table k-table--folds">
                    <thead>
                    <tr>
                        <th class="k-cell--grows">{{ translate('Shop') }}</th>
                        <th>{{ translate('request_time') }}</th>
                        <th>{{ translate('status') }}</th>
                        <th class="k-table__num">{{ translate('amount') }}</th>
                        <th class="k-cell--do"><span class="visually-hidden">{{ translate('Details') }}</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($decided as $withdrawRequest)
                        <tr>
                            <td class="k-cell--key">
                                <b dir="auto">{{ $withdrawRequest?->seller?->shop?->name ?? '—' }}</b>
                                @if (isset($withdrawRequest->seller))
                                    <a class="k-table__under" dir="auto" href="{{route('admin.vendors.view', $withdrawRequest->seller_id)}}">{{ $withdrawRequest->seller->f_name . ' ' . $withdrawRequest->seller->l_name }}</a>
                                @else
                                    <span class="k-table__under">{{ translate('not_found') }}</span>
                                @endif
                            </td>
                            <td><time class="k-quiet" datetime="{{ $withdrawRequest->created_at }}">{{ dateForItsReaders($withdrawRequest->created_at, 'j M Y, g:i A') }}</time></td>
                            <td class="k-cell--state">
                                @if ($withdrawRequest->approved == 1)
                                    <x-k.badge tone="success">{{translate('approved')}}</x-k.badge>
                                @elseif ($withdrawRequest->approved == 2)
                                    <x-k.badge tone="danger">{{translate('denied')}}</x-k.badge>
                                @endif
                            </td>
                            <td class="k-table__num"><b class="k-num">{{ $requestMoney[$withdrawRequest['id']]->written(amount: $withdrawRequest['amount']) }}</b></td>
                            <td class="k-cell--do">
                                @if (isset($withdrawRequest->seller))
                                    <a class="k-round k-round--small" href="{{route('admin.vendors.withdraw_view', ['withdrawId' => $withdrawRequest['id'], 'vendorId'=>$withdrawRequest->seller['id']])}}" title="{{ translate('Details') }}" aria-label="{{ translate('open_the_cheque') }} {{ $withdrawRequest['id'] }}"><x-k.icon name="eye" :size="17" /></a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif

        @if ($withdrawRequests->total() > 0)
            <div class="k-pager">
                <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $withdrawRequests->firstItem() }}–{{ $withdrawRequests->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $withdrawRequests->total() }}</span></span>
                <div>{!! $withdrawRequests->links() !!}</div>
            </div>
        @elseif ($search !== '' || $asked !== 'all')
            <x-k.empty scene="search_none" :title="translate('no_request_fits')">
                <x-slot:action><x-k.button variant="secondary" :href="route('admin.vendors.withdraw_list')">{{ translate('clear_all') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @else
            <x-k.empty scene="receipt" :title="translate('nobody_waits_for_money')" :text="translate('when_a_shop_asks_for_its_money_its_request_stands_here')" />
        @endif
    </div>
@endsection
