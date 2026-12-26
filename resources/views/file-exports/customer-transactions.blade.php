<html>
    <table>
        <thead>
            <tr>
                <th style="font-size:18px">{{translate($data['type'].'_'.'Transactions')}}</th>
            </tr>
            <tr>
                <th>{{translate('Search_Criteria').' '.'-'}}</th>
                <th></th>
                <th>

                    {{translate('customer').' '.'-'.' '.ucwords($data['customer'] == 'all_customers' ? translate('All_Customers') : $data['customer']['f_name'].' '.$data['customer']['l_name'])}}
                    <br>
                    {{translate('transaction_type').' '.'-'.' '.!empty($data['transaction_type']) ?  translate($data['transaction_type']) : translate('all')}}
                    <br>

                        {{translate('from').' '.'-'.' '. ($data['from'] ? date('d M, Y',strtotime($data['from'])) : '') }}
                    <br>
                        {{translate('to').' '.'-'.' '.($data['to'] ? date('d M, Y',strtotime($data['to'])) : '') }}
                    <br>
                </th>
            </tr>
            <tr>
                <th>{{ translate('search_Summary').' '.'-' }}</th>
                <th></th>
                <th>
                    @foreach ($totals as $total)
                    {{translate('total_Debit').($total['caption'] === null ? '' : ' ('.$total['caption'].')').' '.'-'.' '.$total['debit']}}
                    @if (!$loop->last)
                    <br>
                    @endif
                    @endforeach
                </th>
                <th></th>
                <th></th>
                <th>
                    @foreach ($totals as $total)
                    {{translate('total_Credit').($total['caption'] === null ? '' : ' ('.$total['caption'].')').' '.'-'.' '.$total['credit']}}
                    @if (!$loop->last)
                    <br>
                    @endif
                    @endforeach
                </th>
            </tr>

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
</html>
