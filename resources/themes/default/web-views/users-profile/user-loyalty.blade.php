@extends('layouts.front-end.app')

@section('title', translate('my_points'))

@section('content')
    @php
        $points = $totalLoyaltyPoint ?? 0;
        $least = (float) $loyaltyPointMinimumPoint;
        $mayTurn = $walletStatus == 1 && $loyaltyPointStatus == 1;
        $enough = $points > 0 && $points >= $least;
        $written = fn ($count): string => rtrim(rtrim(number_format((float) $count, 2, '.', ''), '0'), '.');
        $icons = ['order_place' => 'cart', 'point_to_wallet' => 'wallet', 'refund_order' => 'undo'];
        $rows = [];
        foreach ($loyaltyPointList as $item) {
            $rows[] = [
                'at' => $item['created_at'],
                'in' => $item['debit'] == 0,
                'icon' => $icons[$item['transaction_type']] ?? 'sparkles',
                'says' => match ($item['transaction_type']) {
                    'order_place' => translate('points_from_an_order'),
                    'refund_order' => translate('points_went_back_with_a_returned_order'),
                    default => translateIfKnown(str_replace('_', ' ', $item['transaction_type'])),
                },
                'about' => is_numeric($item['reference']) && in_array($item['transaction_type'], ['order_place', 'refund_order']) ? translate('order_number') . ': ' . $item['reference'] : null,
                'amount' => $written($item['debit'] != 0 ? $item['debit'] : $item['credit']),
            ];
        }
    @endphp
    <x-lk.room :title="translate('my_points')">
@if ($totalLoyaltyPoint < 0)
        <x-lk.notice role="note" data-points-below-zero-notice class="mb-3">{{ translate('your_points_balance_is_below_zero_because_an_order_was_refunded') }}</x-lk.notice>
@endif
        <div class="lk-drops" data-lk-scheme="dark">
            <x-lk.scene name="bottle_level" :height="200" :driven="$least > 0 ? $points / $least : ($points > 0 ? 1 : 0)" class="lk-drops__bottle" />
            <div class="lk-drops__said">
                <span>{{ translate('you_have') }}</span>
                <strong data-points-balance dir="ltr">{{ $totalLoyaltyPoint ?? 0 }}</strong>
                <span>{{ countedWord(of: 'point', count: abs($points)) }}</span>
            </div>
            <div class="lk-drops__do">
                <p>@if (!$mayTurn){{ translate('points_come_with_every_order_that_reaches_you') }}@elseif ($enough){{ translate('you_can_turn_your_points_into_credit_now') }}@else{{ strtr(translate('this_many_more_and_they_can_become_credit'), [':points' => countOf('point', max(0, $least - $points))]) }}@endif</p>
                @if ($mayTurn)
                    <x-lk.button :kind="$enough ? 'main' : 'line'" icon="repeat" :class="$enough ? '' : 'alert-insufficient-loyalty-point'" :data-lk-open="$enough ? 'convertToCurrency' : null" :data-insufficient-point="translate('insufficient_loyalty_point')">{{ translate('turn_points_into_credit') }}</x-lk.button>
                @endif
            </div>
        </div>

        @if ($mayTurn)
            <ul class="lk-drops__facts">
                @if($loyaltyPointExchangeRate)
                    <li><x-lk.icon name="coins" /><span>{{ $loyaltyPointExchangeRate }} {{ translate('point') }} = {{ $loyaltyPointExchangeWorth }}</span></li>
                @endif
                <li><x-lk.icon name="repeat" /><span>{{ strtr(translate('from_this_many_on_they_can_be_turned'), [':points' => countOf('point', $least)]) }}</span></li>
                <li><x-lk.icon name="wallet" /><span>{{ translate('the_credit_goes_into_your_wallet_and_pays_for_your_orders') }}</span></li>
            </ul>
        @endif

        @include('web-views.partials._account-ledger', [
            'title' => translate('diary_of_the_points'), 'rows' => $rows, 'pages' => $loyaltyPointList, 'address' => route('loyalty'),
            'sources' => ['order_place' => translate('Order_Transactions'), 'refund_order' => translate('Refund_Order'), 'point_to_wallet' => translate('Point_to_wallet')],
            'chosen' => $transactionTypes, 'range' => $transactionRange, 'emptyScene' => 'bottle_empty', 'emptyText' => translate('points_come_with_every_order_that_reaches_you'),
        ])
    </x-lk.room>

    @if ($mayTurn && $enough)
        <x-lk.area name="forms" script />
        <x-lk.window id="convertToCurrency" :title="translate('turn_points_into_credit')" wide="460">
            <form action="{{route('loyalty-exchange-currency')}}" method="POST" id="convert-form" class="lk-turn" data-lk-waits data-lk-worth="{{ route('ajax-loyalty-currency-amount') }}" data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
                @csrf
                <x-lk.field :label="translate('how_many_points')" for="points-to-turn" :hint="strtr(translate('from_this_many_up_to_that_many'), [':least' => $written($least), ':most' => $written($points)])">
                    <input class="form-control" type="number" id="points-to-turn" name="point" min="{{ max(1, $least) }}" max="{{ $points }}" step="any" value="{{ $written($points) }}" inputmode="decimal" dir="ltr" required>
                </x-lk.field>
                <div class="lk-chips">
                    @foreach (array_unique(array_filter([$least, floor($points / 2), $points], fn ($some): bool => $some >= max(1, $least))) as $some)
                        <x-lk.chip data-points="{{ $written($some) }}">{{ $some == $points ? translate('all_of_them') : $written($some) }}</x-lk.chip>
                    @endforeach
                </div>
                <div class="lk-turn__card" aria-live="polite"><span>{{ translate('this_goes_into_your_wallet') }}</span><strong><bdi data-lk-worth-now>…</bdi></strong></div>
            </form>
            <x-slot:foot><x-lk.button kind="main" type="submit" wide form="convert-form">{{ translate('turn_them') }}</x-lk.button></x-slot:foot>
        </x-lk.window>
    @endif
@endsection
