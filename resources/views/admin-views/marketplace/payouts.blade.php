@extends('layouts.admin.app')

@section('title', translate('seller_payouts'))

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_payouts')" :subtitle="translate('ledger-based_payout_requests_-_approve_then_mark_paid,_or_reject_to_release_the_reserved_funds')" />

        @if ($unavailable)
            <x-k.empty scene="hourglass" :title="translate('the_payouts_table_is_not_available_-_run_migrations_first')" />
        @else
            @php
                $lanes = ['' => 'all', 'requested' => 'requested', 'under_review' => 'under_review', 'approved' => 'approved', 'paid' => 'paid', 'rejected' => 'rejected', 'failed' => 'failed'];
                $open = $payouts->getCollection()->whereIn('status', ['requested', 'under_review', 'approved', 'processing']);
                $over = $payouts->getCollection()->diff($open);
            @endphp
            <nav class="k-lanes" aria-label="{{ translate('status') }}">
                @foreach ($lanes as $key => $label)
                    <a class="{{ $key ? 'is-' . str_replace('_', '-', $key) : '' }}" href="{{ route('admin.marketplace.payouts.index', array_filter(['status' => $key])) }}" @if (($status ?? '') === $key || ($key === '' && !$status)) aria-current="true" @endif>
                        {{ translate($label) }} <b class="k-num">{{ number_format($key ? ($counts[$key] ?? 0) : array_sum($counts)) }}</b>
                    </a>
                @endforeach
            </nav>

            @if ($payouts->isEmpty())
                <x-k.empty scene="receipt" :title="$status ? translate('no_payout_is_at_this_step') : translate('no_payout_requests_yet')" :text="translate('when_a_shop_asks_for_its_money_the_request_waits_here')">
                    @if ($status)
                        <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.marketplace.payouts.index') }}">{{ translate('all') }}</a></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($open->isNotEmpty())
                <section class="k-queue">
                    <header><h2 class="k-title">{{ translate('these_wait_for_their_money') }}</h2><p class="k-note">{{ translate('the_oldest_request_stands_first') }}</p></header>
                    <ol>
                        @foreach ($open as $payout)
                            @include('admin-views.marketplace.partials._payout-slip')
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($over->isNotEmpty())
                <section class="k-queue k-queue--over">
                    <header><h2 class="k-title">{{ translate('these_are_settled') }}</h2></header>
                    <ol>
                        @foreach ($over as $payout)
                            @include('admin-views.marketplace.partials._payout-slip')
                        @endforeach
                    </ol>
                </section>
            @endif

            <div class="k-pager">{{ $payouts->links() }}</div>

            @foreach ($payouts as $payout)
                @include('admin-views.marketplace.partials._payout-windows')
            @endforeach
        @endif
    </div>
@endsection
