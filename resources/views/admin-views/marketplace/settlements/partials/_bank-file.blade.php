{{-- The approved settlements as a list for the bank, one file for each currency. Taking it out marks nothing as paid. --}}
@if ($bankFile !== [])
    <section class="k-pane k-sheet k-with-it" id="bank-file">
        <h2 class="k-title">{{ translate('file_for_the_bank') }}</h2>
        <p class="k-note">{{ translate('a_transfer_for_every_approved_settlement_mark_each_paid_once_the_bank_has_sent_it') }}</p>
        <div class="k-table-wrap">
            <table class="k-table k-table--folds">
                <thead><tr><th>{{ translate('currency') }}</th><th class="k-table__num">{{ translate('transfers') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($bankFile as $currency => $ready)
                        <tr>
                            <td class="k-cell--grows">
                                <b dir="ltr">{{ $currency }}</b>
                                @if ($ready['left_out'] > 0)
                                    <span class="k-table__under">{{ translate('left_out_because_the_account_is_missing_or_new_or_the_papers_are_not_complete') }}: <span class="k-num">{{ number_format($ready['left_out']) }}</span></span>
                                @endif
                            </td>
                            <td class="k-table__num" data-k-name="{{ translate('transfers') }}"><span class="k-num">{{ number_format($ready['lines']) }}</span></td>
                            <td class="k-table__num" data-k-name="{{ translate('amount') }}"><b class="k-num">{{ $settlementCurrency->format(amount: (string) $ready['sum'], currency: (string) $currency) }}</b></td>
                            <td class="k-cell--do">
                                @if ($ready['lines'] > 0)
                                    <form action="{{ route('admin.marketplace.settlements.bank-file') }}" method="post">
                                        @csrf
                                        <input type="hidden" name="currency" value="{{ $currency }}">
                                        <button class="k-btn k-btn--secondary"><x-k.icon name="download" :size="16" />{{ translate('download') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
