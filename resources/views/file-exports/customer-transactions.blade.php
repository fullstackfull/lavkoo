@use('App\Services\Documents\SheetFacts')
@php
    $totalsOf = fn (string $side): array => collect($totals)->map(fn (array $total): array => [translate($side === 'debit' ? 'total_Debit' : 'total_Credit') . ($total['caption'] === null ? '' : ' (' . $total['caption'] . ')'), $total[$side]])->all();
    $facts = [
        translate('filter_Criteria') => [
            translate('customer') => SheetFacts::person(person: $data['customer'] ?? null) ?? translate('All_Customers'),
            translate('transaction_type') => translateIfKnown(empty($data['transaction_type']) ? 'all' : $data['transaction_type']),
            translate('from') => SheetFacts::day(date: $data['from'] ?? null),
            translate('to') => SheetFacts::day(date: $data['to'] ?? null),
        ],
        translate('Summary') => [$totalsOf('debit'), null, null, $totalsOf('credit')],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate($data['type'].'_'.'Transactions')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}	</td>
                <td> {{translate('transaction_ID')}}	</td>
                <td> {{translate('customer_Name')}}	</td>
                <td> {{translate('credit')}}</td>
                <td> {{translate('debit')}}</td>
                <td> {{translate('balance')}}</td>
                <td> {{translate('transaction_type')}}</td>
                <td> {{translate('reference')}}</td>
                <td> {{translate('date')}}</td>
            </tr>
            @foreach ($data['transactions'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td>{{$item->transaction_id}}</td>
                    <td>{{ucwords(($item->user?->f_name ?? translate('Customer_not_found!')).' '.$item->user?->l_name)}}</td>
                    @if ($data['type'] == 'wallet')
                        <td>{{walletMoney(movement: $item, amount: $item->credit ?? 0)}}</td>
                        <td>{{walletMoney(movement: $item, amount: $item->debit ?? 0)}}</td>
                        <td>{{walletBalanceMoney(movement: $item, amount: $item->balance ?? 0)}}</td>
                    @elseif($data['type'] == 'loyalty')
                        <td>{{$item->credit}}</td>
                        <td>{{$item->debit}}</td>
                        <td>{{$item->balance}}</td>
                    @endif
                    <td> {{translate($item->transaction_type)}}</td>
                    <td>{{translateIfKnown(str_replace('_', ' ', $item->reference)) }}</td>
                    <td>{{date('d M, Y',strtotime($item->created_at))}}</td>
                </tr>
            @endforeach
        </thead>
    </table>
