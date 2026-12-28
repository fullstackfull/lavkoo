{{-- The statement as it would lie before the shop: where the account stood, what came in and went out by kind, and where it stands now. --}}
@php
    $written = static fn (string|float|null $amount): string => $settlementCurrency->format(amount: $amount, currency: $settlement->currency);
    $byKind = $entries->groupBy(static fn ($entry): string => $entry->entry_type . '|' . $settlementCurrency->of(label: $entry->currency));
@endphp
<article class="k-letter">
    <header class="k-letter__head">
        @include('admin-views.marketplace.partials._shop', ['id' => $settlement->seller_id, 'href' => route('admin.marketplace.ledger', $settlement->seller_id)])
        <p class="k-letter__period">
            <small>{{ translate('period') }}</small>
            <span><time>{{ $settlement->period_start ? dateForItsReaders($settlement->period_start, 'j M Y') : '—' }}</time> – <time>{{ $settlement->period_end ? dateForItsReaders($settlement->period_end, 'j M Y') : '—' }}</time></span>
        </p>
    </header>
    <dl class="k-letter__lines">
        <div class="is-side"><dt>{{ translate('opening_balance') }}</dt><dd><b class="k-num" data-k-figure>{{ $written($settlement->opening_balance) }}</b></dd></div>
        @foreach ($byKind as $kind => $ofKind)
            @php($sum = $ofKind->sum('credit') - $ofKind->sum('debit'))
            <div class="{{ $sum < 0 ? 'is-out' : 'is-in' }}">
                <dt>{{ translate(strtok($kind, '|')) }} <small class="k-num">× {{ number_format($ofKind->count()) }}</small></dt>
                <dd class="k-num">{{ $sum < 0 ? '−' : '+' }} {{ $settlementCurrency->format(amount: abs($sum), currency: $ofKind->first()->currency) }}</dd>
            </div>
        @endforeach
        <div class="is-sum"><dt>{{ translate('credits') }}</dt><dd><b class="k-num" data-k-figure>{{ $written($settlement->total_credits) }}</b></dd></div>
        <div><dt>{{ translate('debits') }}</dt><dd><b class="k-num" data-k-figure>{{ $written($settlement->total_debits) }}</b></dd></div>
        <div class="is-net"><dt>{{ translate('net_this_period') }}</dt><dd><b class="k-num" data-k-figure>{{ $written($settlement->net_amount) }}</b></dd></div>
        <div class="is-side"><dt>{{ translate('closing_balance') }}</dt><dd><b class="k-num" data-k-figure>{{ $written($settlement->closing_balance) }}</b></dd></div>
    </dl>
</article>
