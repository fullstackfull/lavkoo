<html>
    <table>
        <thead>
            <tr>
                <th style="font-size: 18px">{{ translate('Vendor_Vat_Report') }}</th>
            </tr>
            <tr>
                <th>{{ translate('Search_Criteria') . ' - ' }}</th>
                <th></th>
                <th>
                    @if (isset($data['totalOrders']))
                        {{ translate('total_orders') . ' - ' . $data['totalOrders'] }}
                        <br>
                    @endif
                    @if (isset($data['totalOrderAmount']))
                        {{ translate('total_order_amount') . ' - ' }}{{ $data['reportMoney']->printed(figures: $data['totalOrderAmount']) }}
                        <br>
                    @endif
                    @if (isset($data['totalTax']))
                        {{ translate('total_tax') . ' - ' }}{{ $data['reportMoney']->printed(figures: $data['totalTax']) }}
                        <br>
                    @endif
                    @if (isset($data['startDate']))
                        {{ translate('from') . ' - ' . $data['startDate']->format('m/d/Y') }}
                        <br>
                    @endif
                    @if (isset($data['endDate']))
                        {{ translate('to') . ' - ' . $data['endDate']->format('m/d/Y') }}
                        <br>
                    @endif
                    {{ translate('search_Bar_Content') . ' - ' . ($data['search'] ?? translate('N/A')) }}
                </th>
            </tr>
            <tr>
                <td>{{ translate('SL') }}</td>
                <td>{{ translate('Vendor_Info') }}</td>
                <td>{{ translate('Total_Order') }}</td>
                <td>{{ translate('Total_Order_Amount') }}</td>
                <td>{{ translate('VAT_Amount') }}</td>
            </tr>
            @php($count = 1)
            @foreach($data['shopTaxList'] as $key => $shopTaxItem)
                @php($shopItem = $shopTaxItem->first()->shop ?? null)
                <tr>
                    <td>{{ $count++ }}</td>
                    <td>
                        {{ $shopItem['name'] ?? 'N/A' }}
                        <br />
                        @if(!empty($shopItem['contact']))
                            ({{ $shopItem['contact'] }})
                        @endif
                    </td>
                    <td>{{ count($shopTaxItem) }}</td>
                    <td>
                        {{ $data['reportMoney']->printed(figures: $data['reportMoney']->totalOf(transactions: $shopTaxItem, column: 'order_amount')) }}
                    </td>
                    <td>
                        {{ translate('Total') . ' : ' }}{{ $data['reportMoney']->printed(figures: $data['reportMoney']->totalOf(transactions: $shopTaxItem, column: 'tax')) }}
                        @foreach($shopTaxItem?->pluck('orderTaxes')->flatten()->groupBy('tax_on')->sortKeys() as $orderTaxItemKey => $orderTaxItem)
                            @if($orderTaxItemKey == 'basic')
                                @php($groupLabel = ucwords('Order Tax'))
                            @else
                                @php($groupLabel = ucwords(translateIfKnown(str_replace('_', ' ', $orderTaxItemKey))))
                            @endif
                            <br><br>
                            {{ $groupLabel . ' : ' }}
                            @foreach($orderTaxItem->groupBy('tax_name') as $taxItemKey => $taxGroup)
                                <br>
                                {{ ucwords($taxItemKey) . ' : ' }}{{ $data['reportMoney']->printed(figures: $data['reportMoney']->totalOfTaxes(orderTaxes: $taxGroup, transactions: $shopTaxItem)) }}
                            @endforeach
                        @endforeach
                    </td>
                </tr>
            @endforeach
        </thead>
    </table>
</html>
