@extends('layouts.vendor.app')

@section('title', translate('withdraws'))

@section('content')
    @php
        $activeStatus = request('status', 'all');
        $mine = (float) ($vendorWallet?->total_earning ?? 0);
        // The old wallet writes what is asked for with a minus in some of its rows: how much that is, is the figure without it.
        $askedFor = abs((float) ($vendorWallet?->pending_withdraw ?? 0));
        // The name of these three figures says already that several currencies are added in them.
        $added = static fn (string|int|float|null $amount): string => trim(\Illuminate\Support\Str::before($walletMoney->written(amount: $amount), '('));
        $firstCard = $vendorWithdrawMethods->firstWhere('is_default', 1) ?? $vendorWithdrawMethods->first();
    @endphp
    <x-k.area name="shop-day" />
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('withdraws')" :subtitle="translate('how_much_is_yours_and_how_far_each_request_has_come')">
            @if (Route::has('vendor.business-settings.withdraw.export-withdraw-list'))
                <x-slot:actions>
                    <x-k.button :href="route('vendor.business-settings.withdraw.export-withdraw-list')" icon="download">{{ translate('export') }}</x-k.button>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        <section @class(['k-mine k-night', 'is-many' => $account]) aria-label="{{ translate('vendor_Wallet') }}">
            @forelse ($account as $code => $held)
                @php($inASettlement = round($held['balance'] - $held['pending'] - $held['withdrawable'], 4))
                <div class="k-mine__one">
                    @include('vendor-views.dashboard.partials._jar', ['key' => $code, 'free' => $held['available'], 'held' => $held['pending'], 'away' => abs($held['reserved'])])
                    <div class="k-purse__said">
                        <h2>{{ translate('this_is_yours_now') }}</h2>
                        <p class="k-mine__figure k-num">{{ accountMoney($code, $held['available']) }}</p>
                        <dl>
                            @if ($inASettlement > 0)
                                <div class="is-within"><dt>{{ translate('in_a_settlement_being_prepared') }}</dt><dd class="k-num">{{ accountMoney($code, $inASettlement) }}</dd></div>
                            @endif
                            <div class="is-held"><dt>{{ translate('pending_in_return_window') }}</dt><dd class="k-num">{{ accountMoney($code, $held['pending']) }}</dd></div>
                            <div class="is-away"><dt>{{ translate('reserved_for_payouts') }}</dt><dd class="k-num">{{ accountMoney($code, abs($held['reserved'])) }}</dd></div>
                        </dl>
                    </div>
                </div>
            @empty
                <div class="k-mine__one">
                    @include('vendor-views.dashboard.partials._jar', ['key' => 'mine', 'free' => $mine, 'held' => 0, 'away' => $askedFor])
                    <div class="k-purse__said">
                        <h2>{{ translate('this_is_yours_now') }}</h2>
                        <p class="k-mine__figure k-num">{{ $walletMoney->written(amount: $mine) }}</p>
                        <dl>
                            <div class="is-away"><dt>{{ translate('asked_for_and_on_its_way') }}</dt><dd class="k-num">{{ $walletMoney->written(amount: $askedFor) }}</dd></div>
                            <div class="is-gone"><dt>{{ translate('has_reached_you_so_far') }}</dt><dd class="k-num">{{ $walletMoney->written(amount: $vendorWallet?->withdrawn ?? 0) }}</dd></div>
                        </dl>
                    </div>
                </div>
            @endforelse
            <div class="k-mine__end">
                <a class="k-mine__card" href="{{ route('vendor.shop.payment-information.index') }}">
                    <span>{{ translate('it_arrives_here') }}</span>
                    @if ($firstCard)
                        @include('vendor-views.shop.partials._pay-card', ['method' => $firstCard])
                    @else
                        <span class="k-paynew"><x-k.icon name="plus" :size="26" /><b>{{ translate('add_payment_info') }}</b></span>
                    @endif
                </a>
                <div class="k-mine__ask">
                    @if ($whyClosed !== null)
                        <p>{{ $whyClosed }}</p>
                        <x-k.button :href="route('vendor.business-settings.payouts.index')" variant="primary" size="lg">{{ translate('ask_for_your_money') }}</x-k.button>
                    @elseif ($mine <= 0)
                        <span data-k-tip="{{ translate('due_to_no_balance_this_button_is_disable') }}"><x-k.button variant="primary" size="lg" disabled>{{ translate('ask_for_your_money') }}</x-k.button></span>
                    @else
                        <x-k.button variant="primary" size="lg" data-toggle="offcanvas" data-target=".withdraw-request-offcanvas">{{ translate('ask_for_your_money') }}</x-k.button>
                    @endif
                    @if ($account)
                        <details>
                            <summary>{{ translate('the_wallet_with_all_currencies_added') }}<x-k.icon name="chevron-down" :size="16" /></summary>
                            <x-k.facts lines>
                                <div><dt>{{ translate('this_is_yours_now') }}</dt><dd class="k-num">{{ $added($mine) }}</dd></div>
                                <div><dt>{{ translate('asked_for_and_on_its_way') }}</dt><dd class="k-num">{{ $added($askedFor) }}</dd></div>
                                <div><dt>{{ translate('has_reached_you_so_far') }}</dt><dd class="k-num">{{ $added($vendorWallet?->withdrawn ?? 0) }}</dd></div>
                            </x-k.facts>
                        </details>
                    @endif
                </div>
            </div>
        </section>

        <section class="k-pane k-draws-of" aria-labelledby="k-draws-name">
            <header>
                <h2 id="k-draws-name">{{ translate('your_requests') }}</h2>
                <form action="{{ route('vendor.business-settings.withdraw.index') }}" method="GET" role="search">
                    <div class="k-search">
                        <x-k.icon name="search" :size="15" />
                        <input type="search" name="search" class="k-input" placeholder="{{ translate('Search_By_Amount') }}" aria-label="{{ translate('Search_By_Amount') }}" value="{{ requestString('search') }}">
                    </div>
                </form>
                <nav class="k-segments" data-k-segments aria-label="{{ translate('status') }}">
                    <a href="{{ route('vendor.business-settings.withdraw.index') }}" @if ($activeStatus === 'all') aria-current="page" @endif>{{ translate('All_Request') }}</a>
                    <a href="{{ route('vendor.business-settings.withdraw.index', ['status' => 'pending']) }}" @if ($activeStatus === 'pending') aria-current="page" @endif>{{ translate('pending') }}</a>
                    <a href="{{ route('vendor.business-settings.withdraw.index', ['status' => 'approved']) }}" @if ($activeStatus === 'approved') aria-current="page" @endif>{{ translate('approved') }}</a>
                    <a href="{{ route('vendor.business-settings.withdraw.index', ['status' => 'denied']) }}" @if ($activeStatus === 'denied') aria-current="page" @endif>{{ translate('denied') }}</a>
                </nav>
            </header>
            <div id="status-wise-view">
                @include('vendor-views.withdraw._table')
            </div>
        </section>

        @if ($whyClosed === null)
        <div class="withdraw-request-offcanvas offcanvas-sidebar k-asks" role="dialog" aria-modal="true" aria-labelledby="k-draw-name">
            <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
            <div class="offcanvas-content">
                <header class="offcanvas-header">
                    <h2 id="k-draw-name">{{ translate('Withdraw_Request') }}</h2>
                    <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
                </header>
                <form class="k-rest" action="{{ route('vendor.dashboard.withdraw-request') }}" method="post">
                    @csrf
                    <div class="offcanvas-body">
                        @include('vendor-views.withdraw._withdraw-request-form')
                    </div>
                    <footer class="offcanvas-footer k-asks__foot">
                        <button type="reset" class="k-btn k-btn--secondary" data-dismiss="offcanvas">{{ translate('Cancel') }}</button>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('Send_Request') }}</button>
                    </footer>
                </form>
            </div>
        </div>
        @endif
    </div>

    @if ($withdrawRequests->count() > 0)
        @foreach ($withdrawRequests as $key => $withdrawRequest)
            @include('vendor-views.withdraw._withdraw-request-preview', ['withdrawRequest' => $withdrawRequest])
            @if ($withdrawRequest->approved == 0)
                @include('vendor-views.withdraw._withdraw-request-edit', ['withdrawRequest' => $withdrawRequest])
            @endif
        @endforeach
    @endif

    <span id="get-status-filter-route" data-action="{{ route('vendor.business-settings.withdraw.index') }}"></span>
    @include('layouts.vendor.partials.offcanvas._withdraw')
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/withdraw.js') }}"></script>
@endpush
