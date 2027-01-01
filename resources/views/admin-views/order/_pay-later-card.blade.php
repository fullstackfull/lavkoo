{{-- The promise of a buy-now-pay-later provider that pays for this order, what was done with it and what still can be. Expects $order.
     Renders nothing for an order paid any other way. --}}
@php
    $payLaterDesk = app(\App\Services\Payments\Bnpl\BnplOrderDesk::class);
    $paidLater = $payLaterDesk->open($order);
@endphp
@if ($paidLater)
    @php
        $promise = $paidLater->promise;
        $promiseCurrency = $promise->authorised_currency;
        [$promiseTone, $promiseState] = match ($promise->statusEnum()) {
            \App\Enums\Bnpl\AttemptStatus::Authorised => ['info', translate('promised_by_the_provider')],
            \App\Enums\Bnpl\AttemptStatus::PartlyCaptured => ['warning', translate('partly_captured')],
            \App\Enums\Bnpl\AttemptStatus::Captured => ['success', translate('captured_in_full')],
            \App\Enums\Bnpl\AttemptStatus::Cancelled => ['neutral', translate('cancelled_at_the_provider')],
            \App\Enums\Bnpl\AttemptStatus::Expired => ['danger', translate('expired')],
            \App\Enums\Bnpl\AttemptStatus::Failed => ['danger', translate('failed')],
            \App\Enums\Bnpl\AttemptStatus::Mismatch => ['danger', translate('this_promise_is_not_the_one_that_was_asked_for')],
            default => ['neutral', translate('waiting_for_the_provider')],
        };
        $noMoneyFor = in_array($order->order_status, \App\Services\Payments\Bnpl\BnplPaidOrder::DOES_NOT_GO_OUT, true)
            ? null
            : $payLaterDesk->whyItMayNotGoOut($order);
        $figures = [
            translate('promised_by_the_provider') => $promise->authorised_amount,
            translate('captured_so_far') => $promise->captured_amount,
            translate('refunded_so_far') => $promise->refunded_amount,
            translate('left_to_capture') => $promise->capturableRemainder(),
            translate('left_to_refund') => $promise->refundableRemainder(),
        ];
        $operationNames = ['capture' => translate('capture_of_a_payment'), 'cancel' => translate('Cancel'), 'refund' => translate('refund')];
        $answers = [
            \App\Models\BnplAttemptOperation::REQUESTED => ['warning', translate('waiting_for_the_provider')],
            \App\Models\BnplAttemptOperation::SUCCEEDED => ['success', translate('Confirmed')],
            \App\Models\BnplAttemptOperation::FAILED => ['danger', translate('failed')],
        ];
    @endphp
    <section class="k-order__promise" id="pay-later" aria-labelledby="k-promise-title">
            <header>
                <h2 class="k-order__title" id="k-promise-title">{{ translate('buy_now_pay_later') }} <small dir="auto">{{ $promise->provider }}</small></h2>
                <x-k.badge :tone="$promiseTone">{{ $promiseState }}</x-k.badge>
            </header>

            @if ($noMoneyFor)
                <p class="k-order__bad" role="alert">{{ $noMoneyFor }}</p>
            @endif

            <div class="k-order__promises">
                @foreach ($figures as $name => $amount)
                    <div class="k-order__promised">
                        <span class="w-120 flex-shrink-0">{{ $name }}</span>
                        <span>:</span>
                        <span class="fw-semibold">{{ $amount }} {{ $promiseCurrency }}</span>
                    </div>
                @endforeach
                @if ($promise->expires_at && $paidLater->hasSomethingToGiveUp())
                    <div class="k-order__promised">
                        <span class="w-120 flex-shrink-0">{{ translate('valid_until') }}</span>
                        <span>:</span>
                        <span class="fw-semibold">{{ dateForItsReaders($promise->expires_at, 'd M, Y h:i A') }}</span>
                    </div>
                @endif
                @if ($paidLater->othersOfTheSamePromise()->isNotEmpty())
                    <div class="k-order__promised">
                        <span class="w-120 flex-shrink-0">{{ translate('other_orders_this_payment_covers') }}</span>
                        <span>:</span>
                        <span class="fw-semibold">
                            @foreach ($paidLater->othersOfTheSamePromise() as $sharing)
                                <a href="{{ route('admin.orders.details', ['id' => $sharing->id]) }}" class="k-num">{{ $sharing->id }}</a>
                            @endforeach
                        </span>
                    </div>
                @endif
            </div>

            @if ($promise->operations->isNotEmpty())
                <ul class="k-order__done">
                    @foreach ($promise->operations->sortBy('id') as $operation)
                        <li>
                            <span>
                                {{ $operationNames[$operation->operation] }}
                                @if ($operation->operation !== \App\Enums\Bnpl\Operation::Cancel->value)
                                    {{ $operation->amount }} {{ $operation->currency }}
                                @endif
                                <small>
                                    {{ dateForItsReaders($operation->created_at, 'j F Y, g:i A') }}{{ $operation->last_error_code ? ' – ' . $operation->last_error_code : '' }}
                                </small>
                            </span>
                            <x-k.badge :tone="$answers[$operation->state][0]">{{ $answers[$operation->state][1] }}</x-k.badge>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($paidLater->mayBeCaptured())
                <form method="POST" action="{{ route('admin.orders.pay-later.capture', ['id' => $order['id']]) }}">
                    @csrf
                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <div class="k-unit">
                        <input class="form-control" type="number" name="amount" required aria-label="{{ translate('amount') }}"
                               step="{{ $paidLater->smallestAmount() }}" min="{{ $paidLater->smallestAmount() }}"
                               max="{{ $promise->capturableRemainder() }}" value="{{ $payLaterDesk->amountToCapture($paidLater) }}">
                        <span class="k-unit__of">{{ $promiseCurrency }}</span>
                    </div>
                    <x-k.step-up id="pay-later-capture" />
                    <button class="k-btn k-btn--primary k-btn--block" type="submit">{{ translate('capture_this_amount') }}</button>
                </form>
            @endif

            @if ($paidLater->mayBeRefunded())
                <form method="POST" action="{{ route('admin.orders.pay-later.refund', ['id' => $order['id']]) }}"
                      onsubmit="return confirm(@js(asked(translate('Are_you_sure'))))">
                    @csrf
                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <div class="k-unit">
                        <input class="form-control" type="number" name="amount" required aria-label="{{ translate('amount') }}"
                               step="{{ $paidLater->smallestAmount() }}" min="{{ $paidLater->smallestAmount() }}"
                               max="{{ $promise->refundableRemainder() }}">
                        <span class="k-unit__of">{{ $promiseCurrency }}</span>
                    </div>
                    <input class="form-control" name="reason" maxlength="255" placeholder="{{ translate('Refund_reason') }}">
                    @include('admin-views.order._not-handed-over', ['paymentId' => $promise->payment_request_id, 'currency' => $promiseCurrency, 'id' => 'pay-later-refund'])
                    <x-k.step-up id="pay-later-refund" :asks="app(\App\Services\Approvals\RefundApproval::class)->aPayLaterRefundMayWait($promise)" />
                    <button class="k-btn k-btn--danger k-btn--block" type="submit">{{ translate('refund') }}</button>
                </form>
            @endif

            @if ($payLaterDesk->mayGiveUp($paidLater))
                <form method="POST" action="{{ route('admin.orders.pay-later.cancel', ['id' => $order['id']]) }}"
                      onsubmit="return confirm(@js(asked(translate('Are_you_sure'))))">
                    @csrf
                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <x-k.step-up id="pay-later-cancel" />
                    <button class="k-btn k-btn--danger k-btn--block" type="submit">{{ translate('cancel_this_payment_at_the_provider') }}</button>
                </form>
            @endif
    </section>
@endif
