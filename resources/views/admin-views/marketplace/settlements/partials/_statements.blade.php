{{-- The statements, their periods laid over one and the same strip of time, so that one sees whose money is oldest. --}}
@php
    use Illuminate\Support\Carbon;

    $begins = $stretch['from'] ? Carbon::parse($stretch['from'])->startOfDay() : null;
    $ends = $stretch['to'] ? Carbon::parse($stretch['to'])->endOfDay() : null;
    $length = $begins && $ends ? max(1, $begins->diffInSeconds($ends)) : null;
    $place = static fn (Carbon $moment): float => round($begins->diffInSeconds($moment) / $length * 100, 1);
@endphp
<div class="k-table-wrap">
    <table class="k-table k-table--folds k-statements">
        <thead>
            <tr>
                <th>{{ translate('vendor') }}</th>
                <th class="k-statements__time">
                    {{ translate('period') }}
                    @if ($length)<span class="k-statements__axis"><time>{{ dateForItsReaders($begins, 'j M') }}</time><time>{{ dateForItsReaders($ends, 'j M Y') }}</time></span>@endif
                </th>
                <th>{{ translate('status') }}</th>
                <th class="k-table__num">{{ translate('net_amount') }}</th>
                <th>{{ translate('reference') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($settlements as $settlement)
                <tr>
                    <td class="k-cell--grows">
                        @include('admin-views.marketplace.partials._shop', ['shop' => $shops[$settlement->seller_id] ?? null, 'id' => $settlement->seller_id, 'href' => route('admin.marketplace.ledger', $settlement->seller_id)])
                    </td>
                    <td class="k-cell--period">
                        @if ($length && $settlement->period_start && $settlement->period_end)
                            <span class="k-span-of-time" style="--k-from:{{ $place($settlement->period_start) }};--k-to:{{ $place($settlement->period_end) }}" aria-hidden="true"></span>
                            <span class="k-table__under"><span>@unless ($settlement->period_start->isSameDay($settlement->period_end))<time>{{ dateForItsReaders($settlement->period_start, 'j M') }}</time> – @endunless<time>{{ dateForItsReaders($settlement->period_end, 'j M Y') }}</time></span><span>{{ translate('number_of_entries') }}: <b class="k-num">{{ number_format($settlement->entry_count) }}</b></span></span>
                        @else
                            <span class="k-table__under"><span>—</span><span>{{ translate('number_of_entries') }}: <b class="k-num">{{ number_format($settlement->entry_count) }}</b></span></span>
                        @endif
                    </td>
                    <td class="k-cell--state">@include('admin-views.marketplace.partials._settlement-state', ['status' => $settlement->status])</td>
                    <td class="k-table__num k-cell--net"><b class="k-num" data-k-net>{{ $settlementCurrency->format(amount: $settlement->net_amount, currency: $settlement->currency) }}</b></td>
                    <td class="k-cell--do">
                        <a class="k-statements__open" href="{{ route('admin.marketplace.settlements.show', $settlement->id) }}" data-k-tip="{{ translate('view') }}"><bdi>{{ $settlement->reference }}</bdi></a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="k-pager">{!! $settlements->links() !!}</div>
