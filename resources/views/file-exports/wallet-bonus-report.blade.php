@use('App\Services\Documents\SheetFacts')
@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
@use('App\Services\Reports\WalletBonusReport')
@php
    $namesTheMarket = StorefrontResolver::fromConfig()->isEnabled() || $bonuses->contains(static fn ($bonus): bool => StorefrontChoice::isTold(country: $bonus->storefront_country));
    $facts = [
        translate('filter_Criteria') => [
            translate('period') => WalletBonusReport::periods()[$filters['period']],
            translate('from') => $filters['period'] === 'custom_date' ? SheetFacts::day(date: $filters['from']) : null,
            translate('to') => $filters['period'] === 'custom_date' ? SheetFacts::day(date: $filters['to']) : null,
            translate('storefront') => match (true) {
                !$namesTheMarket => null,
                $filters['country'] !== null => StorefrontChoice::nameOf($filters['country']),
                default => translate('all_stores'),
            },
            translate('Customer_Name') => SheetFacts::person(person: $customer) ?? translate('All_Customers'),
            translate('payment_method') => $filters['payment_method'] ? translateIfKnown(str_replace('_', ' ', $filters['payment_method'])) : translate('all'),
            translate('search') => $filters['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('wallet_bonus')" :facts="$facts"/>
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
        @if ($namesTheMarket)
            <th>{{ translate('storefront') }}</th>
        @endif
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
            @if ($namesTheMarket)
                <td>{{ $bonus->storefront_country }}</td>
            @endif
            <td>{{ $bonus->payment_method ? translateIfKnown(str_replace('_', ' ', $bonus->payment_method)) : translate('N/A') }}</td>
            <td>{{ walletMoney(movement: $bonus, amount: $bonus->credit) }}</td>
            <td>{{ walletBalanceMoney(movement: $bonus, amount: $bonus->admin_bonus) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
