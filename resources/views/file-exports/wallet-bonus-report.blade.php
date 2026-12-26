@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Reports\WalletBonusReport')
<html>
<table>
    <thead>
    <tr>
        <th>{{ translate('wallet_bonus') }}</th>
    </tr>
    <tr>
        <th>{{ translate('filter_Criteria') }}</th>
        <th></th>
        <th>
            {{ translate('date_type') }} - {{ WalletBonusReport::periods()[$filters['period']] }}
            @if ($filters['period'] === 'custom_date')
                <br>{{ translate('from') }} - {{ $filters['from']?->format('Y-m-d') ?? 'N/A' }}
                <br>{{ translate('to') }} - {{ $filters['to']?->format('Y-m-d') ?? 'N/A' }}
            @endif
            <br>{{ translate('storefront') }} - {{ $filters['country'] ? StorefrontChoice::nameOf($filters['country']) : translate('all_stores') }}
            <br>{{ translate('Customer_Name') }} - {{ $customer ? $customer->f_name . ' ' . $customer->l_name : translate('All_Customers') }}
            <br>{{ translate('payment_method') }} - {{ $filters['payment_method'] ? translateIfKnown(str_replace('_', ' ', $filters['payment_method'])) : translate('all') }}
            <br>{{ translate('search_Bar_Content') }} - {{ $filters['search'] ?? 'N/A' }}
        </th>
    </tr>
    @foreach ($totals as $total)
        <tr>
            <th>{{ translate('total') }} ({{ orderCurrencyCode(order: $total) }})</th>
            <th></th>
            <th>{{ orderMoney(order: $total, amount: $total['bonus']) }}</th>
        </tr>
    @endforeach
    <tr>
        <th>{{ translate('SL') }}</th>
        <th>{{ translate('transaction_ID') }}</th>
        <th>{{ translate('transaction_date') }}</th>
        <th>{{ translate('Customer_Name') }}</th>
        <th>{{ translate('storefront') }}</th>
        <th>{{ translate('payment_method') }}</th>
        <th>{{ translate('add_fund') }}</th>
        <th>{{ translate('bonus_amount') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($bonuses as $place => $bonus)
        <tr>
            <td>{{ $place + 1 }}</td>
            <td>{{ $bonus->transaction_id }}</td>
            <td>{{ $bonus->created_at?->format('Y-m-d H:i') }}</td>
            <td>{{ $bonus->user ? $bonus->user->f_name . ' ' . $bonus->user->l_name : translate('not_found') }}</td>
            <td>{{ $bonus->storefront_country }}</td>
            <td>{{ $bonus->payment_method ? translateIfKnown(str_replace('_', ' ', $bonus->payment_method)) : 'N/A' }}</td>
            <td>{{ walletMoney(movement: $bonus, amount: $bonus->credit) }}</td>
            <td>{{ walletBalanceMoney(movement: $bonus, amount: $bonus->admin_bonus) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</html>
