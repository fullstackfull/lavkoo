@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('total_subscriber') => count($data['subscription']),
        ],
        translate('filter_Criteria') => [
            translate('sort_by') => empty($data['sortBy']) ? null : translate($data['sortBy'] === 'asc' ? 'Sort_By_Oldest' : 'Sort_By_Newest'),
            translate('Choose_First') => $data['chooseFirst'] ?? null,
            translate('search') => $data['search'] ?? null,
            translate('from') => SheetFacts::day(date: $data['startDate'] ?? null),
            translate('to') => SheetFacts::day(date: $data['endDate'] ?? null),
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('subscriber_list')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}	</td>
                <td> {{translate('email_ID')}}</td>
                <td> {{translate('Subscription_Date')}}</td>
            </tr>
            @foreach ($data['subscription'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td>{{$item->email}}</td>
                    <td> {{date('d M, Y',strtotime($item->created_at))}}</td>
                </tr>
            @endforeach
        </thead>
    </table>
