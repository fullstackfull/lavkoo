@extends('layouts.seller.app')

@section('title', translate('nav_statements'))

@php
    use App\Services\Marketplace\SellerStatementFile;
    use App\Services\SellerCenter\Copy;
    use App\Services\SellerCenter\Shell;

    $buckets = $summary['buckets'] !== null
        ? [['currency_code' => $summary['currency'], 'withdrawable' => $summary['withdrawable']] + $summary['buckets']]
        : $summary['buckets_by_currency'];
    $ranges = $summary['range']['net'] !== null ? [(string) $summary['currency'] => $summary['range']] : collect($summary['range_by_currency'])->keyBy('currency_code')->all();
@endphp

@section('content')
    <div class="k-diary">
        <x-k.page-header :title="translate('nav_statements')" :subtitle="translate('every_line_of_your_account_and_what_it_left_in_it')">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('seller.finance.statements.export', request()->only(['entry_type', 'status', 'from', 'to'])) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a></x-slot:actions>
        </x-k.page-header>

        @foreach ($buckets as $held)
            <x-k.totals :items="[
                ['label' => translate('withdrawable_now'), 'value' => accountMoney(currencyCode: $held['currency_code'], amount: $held['withdrawable'])],
                ['label' => translate('pending'), 'value' => accountMoney(currencyCode: $held['currency_code'], amount: $held['pending'])],
                ['label' => translate('reserved'), 'value' => accountMoney(currencyCode: $held['currency_code'], amount: $held['reserved'])],
                ['label' => translate('paid'), 'value' => accountMoney(currencyCode: $held['currency_code'], amount: abs($held['paid']))],
            ]" />
        @endforeach

        <x-k.data-view :searchable="false">
            <x-slot:quick>
                <a class="k-quick" href="{{ route('seller.finance.statements') }}" @if (!request('entry_type')) aria-current="true" @endif>{{ translate('all') }}</a>
                @foreach (['order_earning', 'commission_charge', 'refund', 'payout'] as $type)
                    <a class="k-quick" href="{{ $filters->urlWith('entry_type', $type) }}" @if (request('entry_type') === $type) aria-current="true" @endif>{{ translate($type) }}</a>
                @endforeach
            </x-slot:quick>
            <x-slot:actions>@include('seller-views.partials._asks-open')</x-slot:actions>
            @if ($filters->chips())<x-slot:filters>@include('seller-views.partials._narrowed')</x-slot:filters> @endif

            @if ($state === 'normal')
                @foreach ($ranges as $code => $range)
                    <p class="k-diary__end">{{ translate('came_in') }}: <b class="k-num">{{ accountMoney(currencyCode: (string) $code, amount: $range['credits']) }}</b>{{ translate('list_comma') }}{{ translate('went_out') }}: <b class="k-num">{{ accountMoney(currencyCode: (string) $code, amount: $range['debits']) }}</b>{{ translate('list_comma') }}{{ translate('what_remains') }}: <b class="k-num">{{ accountMoney(currencyCode: (string) $code, amount: $range['net']) }}</b></p>
                @endforeach
                @foreach ($days as $day => $rows)
                    <section class="k-diary__day">
                        @if ($day !== '')<h2>{{ dateForItsReaders($day, 'l j F Y') }}</h2>@endif
                        <ul>
                            @foreach ($rows as $row)
                                @php $orderUrl = $row['order_id'] ? Shell::route('seller.orders.show', $row['order_id']) : null; @endphp
                                <li class="k-diary__one">
                                    <span class="k-diary__mark"><x-k.icon :name="$row['credit'] > 0 ? 'trend-up' : 'trend-down'" :size="17" /></span>
                                    <div>
                                        <h3>{{ translate($row['entry_type']) }}</h3>
                                        <p>
                                            @if ($row['order_id'])<span>{{ translate('order') }} @if ($orderUrl)<a href="{{ $orderUrl }}">@endif<bdi class="k-num">{{ $row['order_id'] }}</bdi>@if ($orderUrl)</a>@endif</span>@endif
                                            @if ($row['description'])<span dir="auto">{{ $row['description'] }}</span>@endif
                                            <span>{{ translate($row['status']) }}</span>
                                            @if ($row['payout_reference'])<code dir="ltr">{{ $row['payout_reference'] }}</code>@endif
                                            @if ($row['settlement_reference'])<code dir="ltr">{{ $row['settlement_reference'] }}</code>@endif
                                        </p>
                                    </div>
                                    <div class="k-diary__sum">
                                        <b class="k-num" dir="ltr">{{ $row['credit'] > 0 ? '+' : '−' }} {{ accountMoney(currencyCode: $currencies[$row['id']], amount: max($row['credit'], $row['debit'])) }}</b>
                                        <small>{{ translate('balance') }}: <span class="k-num">{{ accountMoney(currencyCode: $currencies[$row['id']], amount: $row['balance_after']) }}</span></small>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                @if ($entries->total() > SellerStatementFile::MOST_LINES)<p class="k-diary__end">{{ Copy::line('the_file_holds_the_newest_n_lines_choose_a_shorter_time_for_the_others', ['count' => number_format(SellerStatementFile::MOST_LINES)]) }}</p>@endif
                <x-slot:pager><x-sc.pager :paginator="$entries" /></x-slot:pager>
            @elseif ($state === 'no_results')
                <x-k.empty scene="search_none" :title="translate('no_line_of_your_account_is_like_this')"><x-slot:action><a class="k-btn k-btn--secondary" href="{{ $filters->urlClearAll() }}">{{ translate('clear_all_filters') }}</a></x-slot:action></x-k.empty>
            @else
                <x-k.empty scene="receipt" :title="translate('nothing_stands_in_your_account_yet')" :text="translate('the_first_order_that_is_delivered_writes_the_first_line')" />
            @endif
        </x-k.data-view>
    </div>
    @include('seller-views.partials._asks', ['title' => translate('which_lines_do_you_want'), 'action' => route('seller.finance.statements')])
@endsection
