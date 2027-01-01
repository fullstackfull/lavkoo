@php
    use App\Services\Refund\CancellationRefund;
    use App\Services\Refund\GivenBack;
    use App\Services\Refund\MoneyOwedAfterACancellation;
    use App\Services\Refund\WhenACancellationRefundsTheWallet;
@endphp
@extends('layouts.admin.app')

@section('title', translate('called_off_and_not_paid_back'))

@section('content')
    <x-k.area name="orders" />
    <div class="content container-fluid k-promises">
        <x-k.page-header :title="translate('called_off_and_not_paid_back')" :subtitle="$orders->isEmpty() ? null : translate('these_customers_paid_for_an_order_that_was_called_off_and_have_not_got_their_money_back')" />

        @if ($orders->isEmpty())
            <x-k.empty scene="rings" :title="translate('nobody_waits_for_their_money')" :text="translate('an_order_comes_here_when_it_was_paid_and_then_called_off_and_its_money_could_not_go_back_by_itself')" />
        @else
            <ol>
                @foreach ($orders as $order)
                    @php
                        $hasAWallet = WhenACancellationRefundsTheWallet::hasAWalletToPay($order);
                        $mayUseTheWallet = CancellationRefund::mayGoIntoTheWalletIfAgreed($order) && $order->still_owed >= (float) $order->order_amount - 0.01;
                        $ways = $mayUseTheWallet ? MoneyOwedAfterACancellation::WAYS : array_values(array_diff(MoneyOwedAfterACancellation::WAYS, [MoneyOwedAfterACancellation::INTO_THE_WALLET]));
                        if ($order->still_owed <= 0) {
                            $ways = $throughTheEngine->wasPaidHere(order: $order) ? [MoneyOwedAfterACancellation::NOTHING_IS_OWED] : [MoneyOwedAfterACancellation::THE_WAY_IT_WAS_PAID, MoneyOwedAfterACancellation::NOTHING_IS_OWED];
                        }
                        $wentBack = $throughTheEngine->toldOf(what: GivenBack::onCancellation(orderId: $order->id), order: $order);
                        $isSentFromHere = $throughTheEngine->wasPaidHere(order: $order);
                        $address = is_string($order->shipping_address_data) ? json_decode($order->shipping_address_data) : $order->shipping_address_data;
                    @endphp
                    <li class="k-promise">
                        <header>
                            <p class="k-promise__asked k-num" dir="ltr">{{ orderMoney(order: $order, amount: $order->still_owed) }}</p>
                            <p class="k-promise__whose"><a href="{{ route('admin.orders.details', ['id' => $order->id]) }}"><b>{{ translate('order') }} <span class="k-num">{{ $order->id }}</span></b></a></p>
                            <time datetime="{{ $order->updated_at?->toIso8601String() }}">{{ dateForItsReaders($order->updated_at, 'j F Y') }}</time>
                        </header>

                        <div class="k-promise__told">
                            <p>{{ $hasAWallet ? nameForItsReaders(trim(($order->customer->f_name ?? '') . ' ' . ($order->customer->l_name ?? ''))) ?: translate('customer') : ($address->contact_person_name ?? translate('guest')) }}</p>
                            <dl>
                                @if ($phone = $hasAWallet ? $order->customer?->phone : ($address->phone ?? null))
                                    <div><dt>{{ translate('phone') }}</dt><dd class="k-num" dir="ltr">{{ $phone }}</dd></div>
                                @endif
                                <div><dt>{{ translate('why_it_waits_for_you') }}</dt><dd>{{ match (true) {
                                    !$hasAWallet => translate('a_guest_has_no_wallet'),
                                    WhenACancellationRefundsTheWallet::goesBackAsItWasPaid($order) => translate('here_money_goes_back_the_way_it_was_paid_unless_the_customer_agrees_to_the_wallet'),
                                    default => translate('it_did_not_go_to_the_wallet_by_itself'),
                                } }}</dd></div>
                            </dl>
                        </div>

                        <div class="k-promise__money">
                            <dl>
                                <div><dt>{{ translate('total_amount') }}</dt><dd class="k-num" dir="ltr">{{ orderMoney(order: $order, amount: $order->order_amount) }}</dd></div>
                                <div><dt>{{ translate('payment_method') }}</dt><dd>{{ translateIfKnown(str_replace('_', ' ', $order->payment_method)) }}</dd></div>
                                @if ($order->transaction_ref)
                                    <div><dt>{{ translate('reference_at_the_provider') }}</dt><dd class="k-num" dir="ltr">{{ $order->transaction_ref }}</dd></div>
                                @endif
                                <div><dt>{{ translate('sold_by') }}</dt><dd>{{ $order->seller_is === 'admin' ? translate('the_platform') : ($order->seller?->shop?->name ?? translate('shop_not_found')) }}</dd></div>
                            </dl>
                        </div>

                        @if ($wentBack)<p class="k-muted" role="status">{{ $wentBack->inWords() }}</p>@endif

                        <footer>
                            <details>
                                <summary>{{ translate('write_down_how_the_money_went_back') }} <x-k.icon name="chevron-down" :size="16" /></summary>
                                <div class="k-promise__ways">
                                    <form method="POST" action="{{ route('admin.refund-section.refund.cancelled-orders.give-back', ['order' => $order->id]) }}">
                                        @csrf
                                        <x-k.field :label="translate('how_it_went_back')" for="k-way-{{ $order->id }}" required>
                                            <select class="form-control" id="k-way-{{ $order->id }}" name="way" required>
                                                @foreach ($ways as $way)
                                                    <option value="{{ $way }}">{{ translate('the_money_went_back_' . $way) }}</option>
                                                @endforeach
                                            </select>
                                        </x-k.field>
                                        @if ($isSentFromHere)
                                            <p class="k-muted">{{ translate('the_way_it_was_paid_sends_the_money_through_the_gateway_when_you_press_the_button') }}</p>
                                        @endif
                                        @if ($mayUseTheWallet)
                                            <p class="k-muted">{{ translate('the_wallet_is_paid_when_you_press_the_button_choose_it_when_the_customer_agreed') }}</p>
                                        @endif
                                        <x-k.field :label="translate('note')" for="k-note-{{ $order->id }}" :hint="translate('the_number_of_the_transfer_or_why_nothing_is_owed')">
                                            <textarea class="form-control" id="k-note-{{ $order->id }}" name="note" rows="2" maxlength="500"></textarea>
                                        </x-k.field>
                                        <x-k.step-up :id="'cancelled-order-' . $order->id" action="refund" :words="false" />
                                        <button class="k-btn k-btn--primary" type="submit">{{ translate('take_it_off_the_list') }}</button>
                                    </form>
                                </div>
                            </details>
                        </footer>
                    </li>
                @endforeach
            </ol>
            {{ $orders->links() }}
        @endif
    </div>
@endsection
