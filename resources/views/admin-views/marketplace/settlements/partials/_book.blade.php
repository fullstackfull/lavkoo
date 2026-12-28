{{-- The book, open: what came in on one page, what went out on the other, and between them, down the fold, what the account held after each line. --}}
@php
    use App\Services\Marketplace\LedgerEntryWords;

    $signs = ['order_earning' => 'orders', 'commission_charge' => 'percent', 'refund' => 'undo', 'return_adjustment' => 'repeat', 'payout' => 'bank', 'penalty' => 'alert', 'bonus' => 'gift', 'manual_adjustment' => 'edit', 'adjustment' => 'edit', 'discount_share' => 'tag', 'shipping_fee' => 'truck'];
    $kind = request('entry_type');
    $days = $entries->getCollection()->groupBy(static fn ($entry): string => $entry->created_at?->format('Y-m-d') ?? '');
@endphp
@if ($kinds->count() > 1)
    <nav class="k-book__kinds" aria-label="{{ translate('type') }}">
        <a href="{{ route('admin.marketplace.ledger', ['sellerId' => $sellerId] + array_filter(['status' => request('status')])) }}" @if (!$kind) aria-current="true" @endif>{{ translate('all') }}</a>
        @foreach ($kinds as $one)
            <a href="{{ route('admin.marketplace.ledger', ['sellerId' => $sellerId, 'entry_type' => $one] + array_filter(['status' => request('status')])) }}" @if ($kind === $one) aria-current="true" @endif>{{ translate($one) }}</a>
        @endforeach
    </nav>
@endif
@if ($entries->isEmpty())
    @if ($kind || request('status'))
        <x-k.empty scene="search_none" :title="translate('nothing_matches_what_you_chose_in_this_ledger')">
            <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.marketplace.ledger', $sellerId) }}">{{ translate('all') }}</a></x-slot:action>
        </x-k.empty>
    @else
        <x-k.empty scene="receipt" :title="translate('this_vendor_has_no_ledger_entries_yet')" />
    @endif
@else
    <section class="k-book">
        <header class="k-book__heads"><h2>{{ translate('credits') }}</h2><span>{{ translate('balance_after') }}</span><h2>{{ translate('debits') }}</h2></header>
        @foreach ($days as $day => $ofDay)
            <h3 class="k-book__day"><time>{{ $day === '' ? '—' : dateForItsReaders($ofDay->first()->created_at, 'j M Y') }}</time></h3>
            <ol>
                @foreach ($ofDay as $entry)
                    <li class="{{ $entry->credit > 0 ? 'is-in' : 'is-out' }}">
                        <div class="k-book__said">
                            <span class="k-book__sign" aria-hidden="true"><x-k.icon :name="$signs[$entry->entry_type] ?? 'coins'" :size="17" /></span>
                            <div>
                                <b>{{ translate($entry->entry_type) }}</b>
                                <small>
                                    {{ LedgerEntryWords::ofItsReference(type: $entry->reference_type, id: $entry->reference_id) }}
                                    @if ($entry->description)<span dir="auto">{{ LedgerEntryWords::of(description: $entry->description) }}</span>@endif
                                </small>
                                <small class="k-book__foot">
                                    <span class="k-num">#{{ $entry->id }}</span>
                                    @if ($entry->created_at)<time>{{ $entry->created_at->format('H:i') }}</time>@endif
                                    <span class="k-place is-{{ $entry->status }}">{{ translate($entry->status) }}</span>
                                    @if ($entry->settlement_id)<a href="{{ route('admin.marketplace.settlements.show', $entry->settlement_id) }}">{{ translate('settlement') }} <span class="k-num">#{{ $entry->settlement_id }}</span></a>@endif
                                </small>
                            </div>
                            <span class="visually-hidden">{{ translate($entry->credit > 0 ? 'credit' : 'debit') }}</span>
                            <strong class="k-num">{{ accountMoney($currencies[$entry->id], $entry->credit > 0 ? $entry->credit : $entry->debit) }}</strong>
                        </div>
                        <span class="visually-hidden">{{ translate('balance_after') }}</span>
                        <span class="k-book__after k-num" data-k-name="{{ translate('balance_after') }}">{{ accountMoney($currencies[$entry->id], $ownBalances[$entry->id] ?? $entry->balance_after) }}</span>
                    </li>
                @endforeach
            </ol>
        @endforeach
    </section>
    <div class="k-pager">{!! $entries->links() !!}</div>
@endif
