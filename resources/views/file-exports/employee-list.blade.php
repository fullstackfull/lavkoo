@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('total_Employee') => count($data['employees']),
            translate('active_Employee') => $data['active'],
            translate('inactive_Employee') => $data['inactive'],
        ],
        translate('filter_Criteria') => [
            translate('role') => SheetFacts::chosen(choice: $data['filter'] ?? null),
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('employee_list')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}	</td>
                <td> {{translate('Employee_Image')}}</td>
                <td> {{translate('Name')}}</td>
                <td> {{translate('phone')}}	</td>
                <td> {{translate('email')}}	</td>
                <td> {{translate('role')}}	</td>
                <td> {{translate('accesses')}} </td>
                <td> {{translate('date_of_Joining')}} </td>
                <td> {{translate('status')}}</td>
            </tr>
            @foreach ($data['employees'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td></td>
                    <td> {{ucwords($item->name)}}</td>
                    <td> {{$item->phone}}</td>
                    <td> {{ $item->email }}</td>
                    <td> {{ucwords($item?->role?->name)}}</td>
                    <td>
                        @if(!empty($item->role->module_access))
                            @foreach ( json_decode($item?->role->module_access) as $value)
                                @isset($value)
                                    {{ucwords(translateIfKnown(str_replace('_',' ',$value)))}}
                                    <br>
                                @endisset
                            @endforeach
                        @endif
                    </td>
                    <td> {{date('d M, Y h:i A',strtotime($item->created_at))}}</td>
                    <td> {{translate($item->status == 1 ? 'active' : 'inactive')}}</td>
                </tr>
            @endforeach
        </thead>
    </table>
