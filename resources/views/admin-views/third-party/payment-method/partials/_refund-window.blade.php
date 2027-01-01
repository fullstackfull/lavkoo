{{-- Money that goes back out of one payment: what was taken, what was already asked back, and the form that asks for more. A payment in dinars is given back
     in fils, whatever currency the platform itself trades in. --}}
@php
    $currency = $attempt->captured_currency ?? $attempt->expected_currency;
    $taken = $attempt->captured_amount ?? $attempt->expected_amount;
    $smallestRefund = \App\Services\MyFatoorah\RefundMoney::smallestUnitOf($currency);
@endphp
<x-k.dialog :id="'refund-' . $attempt->id" :title="translate('giving_money_back')" :lead="translate('myfatoorah_reviews_refunds_before_executing_them_stock_is_not_returned_by_this') . '.'" scene="receipt">
    <div class="k-giveback">
        <p class="k-giveback__taken"><span>{{ translate('captured') }}</span><b class="k-num">{{ amountWithCode(amount: $taken, currencyCode: $currency) }}</b><code dir="ltr">{{ $attempt->external_identifier }}</code></p>

        @if($attempt->refunds->isNotEmpty())
            <section class="k-giveback__before">
                <h3>{{ translate('already_asked_back_from_this_payment') }}</h3>
                <ul>
                    @foreach($attempt->refunds as $refund)
                        <li class="{{ $refund->isExecuted() ? 'is-back' : (in_array($refund->status, ['failed', 'rejected'], true) ? 'is-refused' : 'is-waiting') }}">
                            <b class="k-num">{{ amountWithCode(amount: $refund->amount, currencyCode: $refund->currency) }}</b>
                            <span>{{ match (true) { $refund->isExecuted() => translate('given_back'), in_array($refund->status, ['failed', 'rejected'], true) => translate($refund->status), default => translate('waits_for_the_provider') } }}</span>
                            <small><code dir="ltr">{{ $refund->myfatoorah_reference ?? Str::limit($refund->external_identifier, 14, '…') }}</code></small>
                            <small>{{ dateForItsReaders($refund->requested_at ?? $refund->created_at, 'j F, g:i A') }}</small>
                            @if(!$refund->isExecuted() && !in_array($refund->status, ['failed','rejected'], true))
                                <form action="{{ route('admin.third-party.payment-method.myfatoorah.refunds.executed', $refund->id) }}" method="POST">
                                    @csrf
                                    <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('mark_as_executed') }}</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <form action="{{ route('admin.third-party.payment-method.myfatoorah.attempts.refund', $attempt->id) }}" method="POST" class="k-giveback__form">
            @csrf
            <x-k.field :label="translate('amount') . ' (' . $currency . ')'" :for="'refund-amount-' . $attempt->id" required>
                <input type="number" step="{{ $smallestRefund }}" min="{{ $smallestRefund }}" name="amount" id="refund-amount-{{ $attempt->id }}" class="form-control k-num" dir="ltr" value="{{ $taken }}" required>
            </x-k.field>
            <x-k.field :label="translate('reason_shown_on_the_refund')" :for="'refund-comment-' . $attempt->id">
                <input type="text" name="comment" id="refund-comment-{{ $attempt->id }}" class="form-control" dir="auto" maxlength="200">
            </x-k.field>
            @include('admin-views.order._not-handed-over', ['paymentId' => $attempt->payment_request_id, 'currency' => $currency, 'id' => 'refund-' . $attempt->id])
            <x-k.step-up :id="'refund-' . $attempt->id" class="k-giveback__sure" />
            <x-k.second-approver :id="'refund-' . $attempt->id" :asks="$asksASecondPerson[$attempt->id]" />
            <div class="k-taken__answer">
                <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                <button class="k-btn k-btn--danger" type="submit">{{ translate('request_refund') }}</button>
            </div>
        </form>
    </div>
</x-k.dialog>
