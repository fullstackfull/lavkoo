{{-- The buy-now-pay-later payments nothing settles by itself. Expects $promises, a page of App\Models\BnplPaymentAttempt. --}}
@extends('layouts.admin.app')

@section('title', translate('pay_later_payments_that_need_a_person'))

@section('content')
    <div class="content container-fluid">
        <h1 class="h1 mb-3">{{ translate('pay_later_payments_that_need_a_person') }}</h1>

        <div class="card">
            <div class="card-body">
                @if ($promises->isEmpty())
                    <x-k.empty :title="translate('no_data_found')"/>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle fs-12">
                            <thead>
                            <tr>
                                <th>{{ translate('payment') }}</th>
                                <th>{{ translate('amount') }}</th>
                                <th>{{ translate('captured_so_far') }}</th>
                                <th>{{ translate('refunded_so_far') }}</th>
                                <th>{{ translate('status') }}</th>
                                <th>{{ translate('action') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($promises as $promise)
                                @php
                                    $promiseCurrency = $promise->authorised_currency ?? $promise->requested_currency;
                                    $mayGoBack = $promise->refundableRemainder();
                                @endphp
                                <tr>
                                    <td>
                                        <span class="d-block fw-semibold">{{ $promise->provider }} · {{ $promise->storefront_country }}</span>
                                        <span class="d-block">{{ $promise->provider_reference }}</span>
                                        <span class="d-block text-muted">{{ $promise->external_identifier }}</span>
                                    </td>
                                    <td>{{ $promise->requested_amount }} {{ $promise->requested_currency }}</td>
                                    <td>{{ $promise->captured_amount }} {{ $promiseCurrency }}</td>
                                    <td>{{ $promise->refunded_amount }} {{ $promiseCurrency }}</td>
                                    <td class="overflow-wrap-anywhere">
                                        {{ $promise->status }}
                                        @foreach (array_filter([$promise->last_error_code, $promise->hook_error]) as $why)
                                            <span class="d-block text-muted">{{ $why }}</span>
                                        @endforeach
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.orders.pay-later-promises.ask-again', ['attempt' => $promise->id]) }}" class="mb-1">
                                            @csrf
                                            <button class="btn btn-primary btn-sm w-100" type="submit">{{ translate('ask_the_provider_again') }}</button>
                                        </form>
                                        @if ($promise->hasSomethingToGiveUp())
                                            <form method="POST" action="{{ route('admin.orders.pay-later-promises.cancel', ['attempt' => $promise->id]) }}" class="mb-1"
                                                  onsubmit="return confirm(@js(translate('Are_you_sure')))">
                                                @csrf
                                                <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                                <x-k.step-up :id="'promise-cancel-' . $promise->id" />
                                                <button class="btn btn-outline-danger btn-sm w-100" type="submit">
                                                    {{ translate('cancel_this_payment_at_the_provider') }}
                                                </button>
                                            </form>
                                        @endif
                                        @if ((float) $mayGoBack > 0)
                                            <form method="POST" action="{{ route('admin.orders.pay-later-promises.refund', ['attempt' => $promise->id]) }}"
                                                  onsubmit="return confirm(@js(translate('Are_you_sure')))">
                                                @csrf
                                                <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                                <input class="form-control form-control-sm mb-1" type="number" name="amount" required step="any"
                                                       max="{{ $mayGoBack }}" aria-label="{{ translate('amount') }}">
                                                <input class="form-control form-control-sm mb-1" name="reason" maxlength="255"
                                                       placeholder="{{ translate('Refund_reason') }}">
                                                <x-k.step-up :id="'promise-refund-' . $promise->id" :asks="app(\App\Services\Approvals\RefundApproval::class)->aPayLaterRefundMayWait($promise)" />
                                                <button class="btn btn-outline-danger btn-sm w-100" type="submit">{{ translate('refund') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $promises->links() }}
                @endif
            </div>
        </div>
    </div>
@endsection
