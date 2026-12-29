{{-- The way of this statement, and the one thing that can be done with it now. Approve, then pay: who may do which is decided on the server, a key that is not here is a courtesy. --}}
@php
    $gone = $settlement->status === 'cancelled';
    $approved = in_array($settlement->status, ['approved', 'paid']);
    $paid = $settlement->status === 'paid';
@endphp
<section class="k-links" aria-label="{{ translate('status') }}">
    <ol>
        <li class="{{ $gone ? 'is-broken' : 'is-done' }}">
            <span class="k-links__ring" aria-hidden="true"></span>
            <div>
                <h2>{{ translate($gone ? 'cancelled' : (in_array($settlement->status, ['draft', 'under_review']) ? $settlement->status : 'calculated')) }}</h2>
                @if ($settlement->calculated_at)<p><time>{{ dateForItsReaders($settlement->calculated_at, 'j M Y, H:i') }}</time></p>@endif
                @if ($gone)<p>{{ translate('its_entries_were_released_and_will_be_settled_again') }}</p>@endif
            </div>
        </li>
        @unless ($gone)
            <li class="{{ $approved ? 'is-done' : 'is-next' }}">
                <span class="k-links__ring" aria-hidden="true"></span>
                <div>
                    <h2>{{ translate('approved') }}</h2>
                    @if ($settlement->approved_at)
                        <p>{{ translate('approved_by') }} <b dir="auto">{{ $approver ?? '#' . $settlement->approved_by }}</b></p>
                        <p><time>{{ dateForItsReaders($settlement->approved_at, 'j M Y, H:i') }}</time></p>
                    @elseif (!$approved)
                        <p>{{ translate('nobody_has_approved_it_yet') }}</p>
                    @endif
                    @if (!in_array($settlement->status, ['paid', 'cancelled']))
                        @if ($settlement->status !== 'approved')
                            <div class="k-links__do">
                                <form action="{{ route('admin.marketplace.settlements.approve', $settlement->id) }}" method="post">
                                    @csrf
                                    <button class="k-btn k-btn--primary" data-k-sure="{{ translate('approve_this_settlement') }}"><x-k.icon name="check" :size="17" />{{ translate('approve') }}</button>
                                </form>
                                <form action="{{ route('admin.marketplace.settlements.cancel', $settlement->id) }}" method="post">
                                    @csrf
                                    <button class="k-btn k-btn--ghost k-links__cancel" data-k-sure="{{ translate('cancel_and_release_its_entries') }}">{{ translate('cancel') }}</button>
                                </form>
                            </div>
                        @endif
                    @endif
                </div>
            </li>
            <li class="{{ $paid ? 'is-done is-last' : ($approved ? 'is-next' : 'is-ahead') }}">
                <span class="k-links__ring" aria-hidden="true"></span>
                <div>
                    <h2>{{ translate('paid') }}</h2>
                    @if ($settlement->paid_at)<p><time>{{ dateForItsReaders($settlement->paid_at, 'j M Y, H:i') }}</time></p>@endif
                    @if ($settlement->payout_reference)<p>{{ translate('payout_reference_bank_transfer_id') }}: <bdi><b>{{ $settlement->payout_reference }}</b></bdi></p>@endif
                    @if (!$approved)<p>{{ translate('it_can_be_paid_after_it_is_approved') }}</p>@endif
                    @if ($settlement->status === 'approved')
                        <form class="k-links__pay" action="{{ route('admin.marketplace.settlements.mark-paid', $settlement->id) }}" method="post">
                            @csrf
                            <label for="payout_reference">{{ translate('payout_reference_bank_transfer_id') }}</label>
                            <input type="text" id="payout_reference" name="payout_reference" class="form-control" autocomplete="off">
                            <button class="k-btn k-btn--primary" data-k-sure="{{ translate('mark_this_settlement_paid') }}"><x-k.icon name="coins" :size="17" />{{ translate('mark_paid') }}</button>
                        </form>
                    @endif
                </div>
            </li>
        @endunless
    </ol>
</section>
