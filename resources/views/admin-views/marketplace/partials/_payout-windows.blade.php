{{-- What a payout asks before it is turned down, paid or marked as failed. --}}
@php
    use App\Services\Marketplace\PayoutDestinations;
@endphp
@if (in_array($payout->status, ['requested', 'under_review', 'approved']))
    <x-k.dialog scene="rings_apart" :id="'reject-' . $payout->id" :title="translate('reject_payout')" :lead="translate('rejecting_releases_the_reserved_amount_back_to_the_sellers_available_balance')">
        <form action="{{ route('admin.marketplace.payouts.reject', $payout->id) }}" method="post">
            @csrf
            <div class="modal-body">
            <p class="k-slip__about"><bdi class="k-num">{{ $payout->reference }}</bdi><b class="k-num">{{ accountMoney($payout->currency, $payout->amount) }}</b></p>
            <x-k.field :label="translate('reason_(optional)')" :for="'reject-note-' . $payout->id"><textarea name="note" id="reject-note-{{ $payout->id }}" class="form-control" rows="3"></textarea></x-k.field>
            </div>
            <footer class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button type="submit" class="k-btn k-btn--danger">{{ translate('reject') }}</button>
            </footer>
        </form>
    </x-k.dialog>
@endif
@if (in_array($payout->status, ['approved', 'processing', 'paid']))
    <x-k.dialog scene="sand_turn" :id="'fail-' . $payout->id" :title="translate('mark_payout_failed')" :lead="translate('a_failed_transfer_means_the_money_never_left_so_it_goes_back_to_the_sellers_available_balance')">
        <form action="{{ route('admin.marketplace.payouts.mark-failed', $payout->id) }}" method="post">
            @csrf
            <div class="modal-body">
            <p class="k-slip__about"><bdi class="k-num">{{ $payout->reference }}</bdi><b class="k-num">{{ accountMoney($payout->currency, $payout->amount) }}</b></p>
            <x-k.field :label="translate('what_the_bank_said')" :for="'fail-note-' . $payout->id"><textarea name="note" id="fail-note-{{ $payout->id }}" class="form-control" rows="3"></textarea></x-k.field>
            </div>
            <footer class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button type="submit" class="k-btn k-btn--danger">{{ translate('mark_failed') }}</button>
            </footer>
        </form>
    </x-k.dialog>
@endif
@if ($payout->status === 'approved')
    <x-k.dialog scene="receipt" :id="'pay-' . $payout->id" :title="translate('mark_payout_paid')">
        <form action="{{ route('admin.marketplace.payouts.mark-paid', $payout->id) }}" method="post">
            @csrf
            <div class="modal-body">
            <p class="k-slip__about"><bdi class="k-num">{{ $payout->reference }}</bdi></p>
            <p class="k-slip__pays k-num">{{ $payout->payout_currency && $payout->payout_amount ? amountWithCode($payout->payout_amount, $payout->payout_currency) : accountMoney($payout->currency, $payout->amount) }}</p>
            <dl class="k-slip__account">
                @forelse ($accountsPaidIntoInFull[$payout->id] ?? [] as $label => $value)
                    <div><dt>{{ PayoutDestinations::nameOf(field: $label) }}</dt><dd class="user-select-all"><bdi>{{ $value }}</bdi></dd></div>
                @empty
                    <div><dt>{{ translate('no_account_is_written_on_this_request') }}</dt></div>
                @endforelse
            </dl>
            <x-k.field :label="translate('payment_reference')" :for="'payment-reference-' . $payout->id" :hint="translate('bank_transfer_reference')"><input type="text" name="payment_reference" id="payment-reference-{{ $payout->id }}" class="form-control" autocomplete="off"></x-k.field>
            </div>
            <footer class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('mark_paid') }}</button>
            </footer>
        </form>
    </x-k.dialog>
@endif
