@use('App\Services\Reports\WalletBonusReport')
@php
    $isRightToLeft = (session('direction') ?? 'ltr') === 'rtl';
    $start = $isRightToLeft ? 'right' : 'left';
    $end = $isRightToLeft ? 'left' : 'right';
    $answers = [];
    foreach ($totals as $total) {
        $answers[] = [count($totals) > 1 ? orderCurrencyCode(order: $total) : translate('bonus_amount'), orderMoney(order: $total, amount: $total['bonus'])];
    }
@endphp
<x-paper :title="translate('wallet_bonus')">
    @if ($answers !== [])
        <x-paper.answer :figures="$answers" :says="count($answers) > 1 ? translate('bonus_amount') : null"/>
    @endif
    <x-paper.facts :facts="[
        translate('duration') => $filters['period'] === 'custom_date'
            ? $filters['from']?->format('Y-m-d') . ' - ' . $filters['to']?->format('Y-m-d')
            : WalletBonusReport::periods()[$filters['period']],
    ]"/>
    <table class="paper-rows paper-list" width="100%">
        <thead>
            <tr>
                <th width="8%" align="center">{{ translate('SL') }}</th>
                <th align="{{ $start }}">{{ translate('transaction_date') }}</th>
                <th align="{{ $start }}">{{ translate('Customer_Name') }}</th>
                <th align="{{ $start }}">{{ translate('payment_method') }}</th>
                <th align="{{ $end }}">{{ translate('bonus_amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($bonuses as $place => $bonus)
                <tr>
                    <td align="center">{{ $place + 1 }}</td>
                    <td align="{{ $start }}"><bdo dir="ltr">{{ $bonus->created_at?->format('Y-m-d H:i') }}</bdo></td>
                    <td align="{{ $start }}">{{ $bonus->user ? $bonus->user->f_name . ' ' . $bonus->user->l_name : translate('not_found') }}</td>
                    <td align="{{ $start }}">{{ $bonus->payment_method ? \App\Services\Payments\NameOfAGateway::shown(key: $bonus->payment_method) : '—' }}</td>
                    <td align="{{ $end }}"><span dir="ltr">{{ walletBalanceMoney(movement: $bonus, amount: $bonus->admin_bonus) }}</span></td>
                </tr>
            @endforeach
            @if ($bonuses->isEmpty())
                <tr>
                    <td colspan="5" align="center">{{ translate('no_wallet_bonus_was_given_in_this_period') }}</td>
                </tr>
            @endif
            @foreach ($totals as $total)
                <tr class="paper-total">
                    <td colspan="4" align="{{ $start }}">{{ translate('total') }} ({{ orderCurrencyCode(order: $total) }})</td>
                    <td align="{{ $end }}"><span dir="ltr">{{ orderMoney(order: $total, amount: $total['bonus']) }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-paper>
