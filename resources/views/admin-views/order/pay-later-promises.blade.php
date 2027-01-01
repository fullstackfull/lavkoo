{{-- The buy-now-pay-later payments nothing settles by itself. Expects $promises, a page of App\Models\BnplPaymentAttempt. --}}
@php
    use App\Services\Storefront\StorefrontChoice;
@endphp
@extends('layouts.admin.app')

@section('title', translate('pay_later_payments_that_need_a_person'))

@section('content')
    @php
        // The answers a person can read; any other is shown as the provider or the shop wrote it.
        $inWords = [
            'the_authorised_amount_is_not_the_one_requested', 'the_authorised_currency_is_not_the_one_requested', 'the_success_hook_returned_and_there_is_no_order',
            'already_paid_elsewhere', 'the_provider_moved_another_amount_than_was_asked', 'the_provider_took_money_and_did_not_say_how_much',
            'the_provider_answered_in_another_currency_or_in_no_readable_amount', 'the_answer_is_about_another_promise',
        ];
    @endphp
    <x-k.area name="orders" />
    <div class="content container-fluid k-promises">
        <x-k.page-header :title="translate('pay_later_payments_that_need_a_person')" :subtitle="$promises->isEmpty() ? null : translate('these_payments_wait_for_you')" />

        @if ($promises->isEmpty())
            <x-k.empty scene="rings" :title="translate('no_payment_waits_for_you')" :text="translate('a_payment_comes_here_when_the_provider_and_the_shop_do_not_agree')" />
        @else
            <ol>
                @foreach ($promises as $promise)
                    @php
                        $promiseCurrency = $promise->authorised_currency ?? $promise->requested_currency;
                        $mayGoBack = $promise->refundableRemainder();
                        $asked = (float) $promise->requested_amount;
                        $taken = $asked > 0 ? min(100, round((float) $promise->captured_amount / $asked * 100, 1)) : 0;
                        $isGivenUp = $promise->hasSomethingToGiveUp();
                        $isRefunded = (float) $mayGoBack > 0;
                    @endphp
                    <li class="k-promise">
                        <header>
                            <p class="k-promise__asked k-num" dir="ltr">{{ $promise->requested_amount }} <small>{{ $promise->requested_currency }}</small></p>
                            <p class="k-promise__whose"><b>{{ Str::headline($promise->provider) }}</b>@if (StorefrontChoice::isTold(country: $promise->storefront_country)) <span>{{ StorefrontChoice::nameOf(country: (string) $promise->storefront_country) }}</span>@endif</p>
                            @if ($promise->created_at)<time datetime="{{ $promise->created_at->toIso8601String() }}">{{ dateForItsReaders($promise->created_at, 'j F Y') }}</time>@endif
                        </header>

                        <div class="k-promise__told">
                            @forelse (array_filter([$promise->last_error_code, $promise->hook_error]) as $why)
                                @if (in_array($why, $inWords, true))
                                    <p title="{{ $why }}">{{ translate($why) }}</p>
                                @else
                                    <p><bdi>{{ $why }}</bdi></p>
                                @endif
                            @empty
                                <p>{{ translate($promise->status) }}</p>
                            @endforelse
                            <dl>
                                <div><dt>{{ translate('reference_at_the_provider') }}</dt><dd class="k-num" dir="ltr">{{ $promise->provider_reference ?? '—' }}</dd></div>
                                <div><dt>{{ translate('reference_at_the_shop') }}</dt><dd class="k-num" dir="ltr">{{ $promise->external_identifier }}</dd></div>
                            </dl>
                        </div>

                        <div class="k-promise__money">
                            <i style="--k-taken: {{ $taken }}%" aria-hidden="true"></i>
                            <dl>
                                <div><dt>{{ translate('captured_so_far') }}</dt><dd class="k-num" dir="ltr">{{ $promise->captured_amount }} {{ $promiseCurrency }}</dd></div>
                                <div><dt>{{ translate('refunded_so_far') }}</dt><dd class="k-num" dir="ltr">{{ $promise->refunded_amount }} {{ $promiseCurrency }}</dd></div>
                                <div><dt>{{ translate('status') }}</dt><dd>{{ translate($promise->status) }}</dd></div>
                            </dl>
                        </div>

                        <footer>
                            <form method="POST" action="{{ route('admin.orders.pay-later-promises.ask-again', ['attempt' => $promise->id]) }}">
                                @csrf
                                <button class="k-btn k-btn--primary" type="submit">{{ translate('ask_the_provider_again') }}</button>
                            </form>
                            @if ($isGivenUp || $isRefunded)
                                <details>
                                    <summary>{{ translate('give_money_back_or_cancel') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                                    <div class="k-promise__ways">
                                        @if ($isRefunded)
                                            <form method="POST" action="{{ route('admin.orders.pay-later-promises.refund', ['attempt' => $promise->id]) }}"
                                                  onsubmit="return confirm(@js(asked(translate('Are_you_sure'))))">
                                                @csrf
                                                <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                                <div class="k-field">
                                                    <label for="k-back-{{ $promise->id }}">{{ translate('amount') }}</label>
                                                    <input class="form-control" id="k-back-{{ $promise->id }}" type="number" inputmode="decimal" name="amount" required step="any" max="{{ $mayGoBack }}" aria-describedby="k-most-{{ $promise->id }}">
                                                    <small id="k-most-{{ $promise->id }}">{{ translate('at_most') }}: <span class="k-num" dir="ltr">{{ $mayGoBack }} {{ $promiseCurrency }}</span></small>
                                                </div>
                                                <div class="k-field">
                                                    <label for="k-why-{{ $promise->id }}">{{ translate('Refund_reason') }}</label>
                                                    <input class="form-control" id="k-why-{{ $promise->id }}" name="reason" maxlength="255">
                                                </div>
                                                @include('admin-views.order._not-handed-over', ['paymentId' => $promise->payment_request_id, 'currency' => $promiseCurrency, 'id' => 'promise-refund-' . $promise->id])
                                                <x-k.step-up :id="'promise-refund-' . $promise->id" :asks="app(\App\Services\Approvals\RefundApproval::class)->aPayLaterRefundMayWait($promise)" />
                                                <button class="k-btn k-btn--secondary" type="submit">{{ translate('refund') }}</button>
                                            </form>
                                        @endif
                                        @if ($isGivenUp)
                                            <form method="POST" action="{{ route('admin.orders.pay-later-promises.cancel', ['attempt' => $promise->id]) }}"
                                                  onsubmit="return confirm(@js(asked(translate('Are_you_sure'))))">
                                                @csrf
                                                <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                                <x-k.step-up :id="'promise-cancel-' . $promise->id" />
                                                <button class="k-btn k-btn--danger" type="submit">{{ translate('cancel_this_payment_at_the_provider') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </details>
                            @endif
                        </footer>
                    </li>
                @endforeach
            </ol>
            {{ $promises->links() }}
        @endif
    </div>
@endsection
