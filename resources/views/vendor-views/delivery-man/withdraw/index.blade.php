@extends('layouts.vendor.app')

@section('title', translate('requests_to_be_paid'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        $states = ['all' => translate('all'), 'pending' => translate('wait_for_you'), 'approved' => translate('you_paid'), 'denied' => translate('you_refused')];
        $asked = array_key_exists(requestString('status'), $states) ? requestString('status') : 'all';
        $search = requestString('searchValue');
    @endphp
    <x-k.area name="team" />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('requests_to_be_paid')" :subtitle="translate('your_riders_ask_for_the_fees_they_earned_and_you_answer')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary withdraw-export-btn" href="{{ route('vendor.delivery-man.withdraw.export', ['searchValue'=> request('searchValue') ?? '', 'status' => $asked]) }}"
                   data-base-url="{{ route('vendor.delivery-man.withdraw.export', ['searchValue'=> request('searchValue') ?? '']) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-talk__ask">
            <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                @foreach ($states as $state => $stateName)
                    <a href="{{ route('vendor.delivery-man.withdraw.index', array_filter(['status' => $state === 'all' ? null : $state, 'searchValue' => $search])) }}" @if ($asked === $state) aria-current="page" @endif>{{ $stateName }}</a>
                @endforeach
            </nav>
            <form action="{{ url()->current() }}" method="GET" class="k-search" role="search">
                @if ($asked !== 'all')<input type="hidden" name="status" value="{{ $asked }}">@endif
                <x-k.icon name="search" :size="15" />
                <input type="search" name="searchValue" class="k-input" placeholder="{{translate('search_by_name')}}" aria-label="{{translate('search_by_name')}}" value="{{ requestString('searchValue') }}">
            </form>
        </div>

        <div id="status-wise-view">
            @include('vendor-views.delivery-man.withdraw._table')
        </div>
    </div>
    <div class="withdraw-info-sidebar-wrap withdraw-details-view"></div>
@endsection

@push('script_2')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/withdraw.js')}}"></script>
@endpush
