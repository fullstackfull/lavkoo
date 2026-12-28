@extends('layouts.admin.app')

@section('title', translate('payouts_of_the_riders'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        $states = ['all' => translate('all'), 'pending' => translate('pending'), 'approved' => translate('approved'), 'denied' => translate('denied')];
        $asked = array_key_exists(requestString('status'), $states) ? requestString('status') : 'all';
        $search = requestString('searchValue');
        $sentence = $waiting['count'] ? translate('requests_waiting') . ': ' . $waiting['count'] . '. ' . translate('the_oldest_asked') . ' ' . $waiting['oldest']?->diffForHumans() : translate('every_request_of_the_riders_is_answered');
    @endphp
    <x-k.area name="team" />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('which_rider_waits_for_pay')" :subtitle="$sentence" />

        <div class="k-wages__ask">
            <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                @foreach ($states as $state => $stateName)
                    <a href="{{ route('admin.delivery-man.withdraw-list', array_filter(['status' => $state === 'all' ? null : $state, 'searchValue' => $search])) }}" @if ($asked === $state) aria-current="page" @endif>{{ $stateName }}</a>
                @endforeach
            </nav>
            <form action="{{ url()->current() }}" method="GET" class="k-search" role="search">
                @if ($asked !== 'all')<input type="hidden" name="status" value="{{ $asked }}">@endif
                <x-k.icon name="search" :size="15" />
                <input type="search" name="searchValue" class="k-input" placeholder="{{translate('search_by_name')}}" aria-label="{{ translate('search_by_name') }}" value="{{ requestString('searchValue') ?: '' }}">
            </form>
            <x-k.button variant="secondary" icon="download" id="export-button" :href="route('admin.delivery-man.withdraw-list-export', ['searchValue' => $search, 'status' => $asked])">{{ translate('export') }}</x-k.button>
        </div>

        <div id="status-wise-view">
            @include('admin-views.delivery-man.withdraw._table')
        </div>

        @if ($withdrawRequests->total() > 0)
            <div class="k-pager">
                <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $withdrawRequests->firstItem() }}–{{ $withdrawRequests->lastItem() }}</span> {{ translate('of') }} <span class="k-num" id="withdraw-requests-count">{{ $withdrawRequests->total() }}</span></span>
                <div>{{$withdrawRequests->links()}}</div>
            </div>
        @endif
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasWithdraw" aria-labelledby="offcanvasWithdrawLabel">
        <div class="offcanvas-header">
            <h3 class="offcanvas-title" id="offcanvasWithdrawLabel">{{ translate('pay_of_a_rider') }}</h3>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </div>
        <div class="offcanvas-body withdraw-details-view"></div>
    </div>
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/admin/withdraw.js')}}"></script>
@endpush
