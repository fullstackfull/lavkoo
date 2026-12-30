{{-- Money that was taken and has no order, or an order that costs more. Expects $cases, a page of App\Models\PaymentFollowUp, $ordersOfCases by the group they were placed in,
    $basketsOfToday by the case, for payments that kept no basket, and $mayBeTriedAgain, the cases another attempt can change. --}}
@php use App\Exceptions\PaidBasketCannotBeOrderedException; @endphp
<section aria-labelledby="payment-cases-title" class="mb-4" id="payment-cases">
    <header class="k-pane__head mb-2">
        <h2 class="k-title" id="payment-cases-title">{{ translate('payments_that_wait_for_you') }}</h2>
        <span class="k-note">{{ translate('the_money_was_taken_and_stays_with_the_shop_until_you_decide') }}</span>
    </header>
    @if ($cases->isEmpty())
        <p class="k-note">{{ translate('every_payment_has_its_order') }}</p>
    @else
        <div class="k-table-wrap">
            <table class="k-table k-table--folds">
                <thead>
                    <tr>
                        <th>{{ translate('payment') }}</th>
                        <th>{{ translate('customer') }}</th>
                        <th>{{ translate('why') }}</th>
                        <th class="k-table__num">{{ translate('amount') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($cases as $case)
                        @php
                            $payer = json_decode((string) $case->payment?->payer_information, true) ?: [];
                            $orders = $ordersOfCases->get($case->order_group_id) ?? collect();
                        @endphp
                        <tr>
                            <td class="k-cell--grows">
                                <b>{{ Str::headline((string) $case->payment?->payment_method) }}</b>
                                <span class="k-table__under">
                                    <bdi class="k-num" dir="ltr">{{ $case->payment?->transaction_id ?? $case->payment_id }}</bdi>
                                    @if ($case->payment?->created_at)<time datetime="{{ $case->payment->created_at->toIso8601String() }}">{{ dateForItsReaders($case->payment->created_at, 'j M Y H:i') }}</time>@endif
                                </span>
                            </td>
                            <td>
                                <bdi>{{ $payer['name'] ?? '—' }}</bdi>
                                <span class="k-table__under">
                                    @if (!empty($payer['phone']))<bdi dir="ltr">{{ $payer['phone'] }}</bdi>@endif
                                    <span>{{ $case->customer_told_at ? translate('the_customer_was_told') : translate('the_customer_was_not_told') }}</span>
                                </span>
                            </td>
                            <td>
                                {{ $case->reasonInWords() }}
                                @if ($orders->isNotEmpty())
                                    <span class="k-table__under">
                                        @foreach ($orders as $order)<a href="{{ route('admin.orders.details', ['id' => $order->id]) }}">{{ translate('order') }} <span class="k-num">#{{ $order->id }}</span></a>@endforeach
                                    </span>
                                @endif
                            </td>
                            <td class="k-table__num">
                                <b class="k-num">{{ amountWithCode($case->paid_amount, $case->currency_code) }}</b>
                                @if ($case->ordered_amount)<span class="k-table__under"><span>{{ translate('ordered_for') }} <span class="k-num">{{ amountWithCode($case->ordered_amount, $case->currency_code) }}</span></span></span>@endif
                                @if ($case->state === $case::TWICE)
                                    <b class="k-num">{{ $case->second_amount === null ? '—' : amountWithCode($case->second_amount, $case->second_currency) }}</b>
                                    <span class="k-table__under"><bdi class="k-num" dir="ltr">{{ $case->second_reference }}</bdi></span>
                                @endif
                            </td>
                            <td class="k-cell--do">
                                @if (array_key_exists($case->id, $basketsOfToday))
                                    @include('admin-views.marketplace.partials._basket-of-today', ['basket' => $basketsOfToday[$case->id]])
                                @endif
                                @if (in_array($case->id, $mayBeTriedAgain, true))
                                    @php $isASecondOrder = $case->reason === PaidBasketCannotBeOrderedException::ORDERED_ANOTHER_WAY; @endphp
                                    <form method="post" action="{{ route('admin.marketplace.reconciliation.payments.try-again', ['case' => $case->id]) }}">
                                        @csrf
                                        <button class="k-btn k-btn--secondary k-btn--sm" type="submit" @if ($isASecondOrder) onclick="return confirm(@js(asked(translate('Are_you_sure'))))" @endif>{{ $isASecondOrder ? translate('order_it_all_the_same') : translate('try_again') }}</button>
                                    </form>
                                @endif
                                <details>
                                    <summary>{{ translate('take_it_off_the_list') }}</summary>
                                    <form method="post" action="{{ route('admin.marketplace.reconciliation.payments.close', ['case' => $case->id]) }}">
                                        @csrf
                                        <x-k.field :label="translate('what_was_done_about_it')" :for="'case-note-' . $case->id" :hint="translate('no_money_moves_by_it')">
                                            <input class="form-control" id="case-note-{{ $case->id }}" name="note" maxlength="255" required>
                                        </x-k.field>
                                        <button class="k-btn k-btn--secondary k-btn--sm mt-2" type="submit">{{ translate('save') }}</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="k-pager">{!! $cases->links() !!}</div>
    @endif
</section>
