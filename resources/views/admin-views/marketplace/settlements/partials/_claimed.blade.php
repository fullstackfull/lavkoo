{{-- Every entry of the ledger this settlement took: the settlement is not a figure, it is exactly these lines. --}}
@php
    use App\Services\Marketplace\LedgerEntryWords;
@endphp
<h2 class="k-title k-claimed__title">{{ translate('claimed_ledger_entries') }} <span class="k-num">{{ number_format($settlement->entry_count) }}</span></h2>
@if ($entries->isEmpty())
    <p class="k-claimed__none">{{ $settlement->status === 'cancelled' ? translate('its_entries_were_released_and_will_be_settled_again') : translate('no_data_found') }}</p>
@else
    <div class="k-table-wrap">
        <table class="k-table k-table--folds k-claimed">
            <thead>
                <tr>
                    <th>{{ translate('type') }}</th>
                    <th>{{ translate('reference') }}</th>
                    <th class="k-table__num">{{ translate('credit') }}</th>
                    <th class="k-table__num">{{ translate('debit') }}</th>
                    <th class="k-table__num">{{ translate('balance_after') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td class="k-cell--key"><strong>{{ translate($entry->entry_type) }}</strong> <small class="k-num">#{{ $entry->id }}</small></td>
                        <td class="k-claimed__of">
                            <div>
                                {{ LedgerEntryWords::ofItsReference(type: $entry->reference_type, id: $entry->reference_id) ?? '—' }}
                                @if ($entry->description)<span class="k-table__under">{{ LedgerEntryWords::of(description: $entry->description) }}</span>@endif
                            </div>
                        </td>
                        <td class="k-table__num is-in {{ $entry->credit > 0 ? '' : 'is-none' }}"><span class="k-num" data-k-credit>{{ $entry->credit > 0 ? $settlementCurrency->format(amount: $entry->credit, currency: $entry->currency) : '—' }}</span></td>
                        <td class="k-table__num is-out {{ $entry->debit > 0 ? '' : 'is-none' }}"><span class="k-num" data-k-debit>{{ $entry->debit > 0 ? $settlementCurrency->format(amount: $entry->debit, currency: $entry->currency) : '—' }}</span></td>
                        <td class="k-table__num"><span class="k-num" data-k-after>{{ $settlementCurrency->format(amount: $settlement->hasBalances() ? $entry->balance_after : null, currency: $entry->currency) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
