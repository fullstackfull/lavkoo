@php
    $facts = [
        translate('Summary') => [
            translate('total_Brand') => count($data['brands']),
            translate('active_Brand') => $data['active'],
            translate('inactive_Brand') => $data['inactive'],
        ],
        translate('filter_Criteria') => [
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('brand_List')" :facts="$facts"/>
        <tr>
            <td> {{ translate('SL') }} </td>
            <td> {{ translate('brand_Logo') }}</td>
            <td> {{ translate('name') }}</td>
            <td> {{ translate('total_Product') }} </td>
            <td> {{ translate('total_Order') }} </td>
            <td> {{ translate('status') }} </td>
        </tr>
        @foreach ($data['brands'] as $key => $item)
            <tr>
                <td> {{ ++$key }} </td>
                <td></td>
                <td> {{ $item['defaultName'] }}</td>
                <td> {{ $item->brand_all_products_count }}</td>
                <td> {{ $item['order_lines_count'] }}</td>
                <td> {{ translate($item->status == 1 ? 'active' : 'inactive') }}</td>
            </tr>
        @endforeach
    </thead>
</table>
