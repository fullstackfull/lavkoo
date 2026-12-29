@php
    $facts = [
        translate('Summary') => [
            translate('active_Employee_Role') => $data['active'],
            translate('inactive_Employee_Role') => $data['inActive'],
            translate('search') => $data['searchValue'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('employee_Role_List')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}	</td>
        <td> {{translate('role_name')}}</td>
        <td> {{translate('modules')}}</td>
        <td> {{translate('created_at')}}</td>
        <td> {{translate('status')}}</td>
    </tr>
    @foreach ($data['roles'] as $key=>$item)
        <tr>
            <td> {{++$key}}	</td>
            <td>{{ucwords($item['name'])}}</td>
            <td>
                @if($item['module_access'] != null)
                    @foreach((array)json_decode($item['module_access']) as $module)
                        {{translate(str_replace('_',' ', $module))}} <br>
                    @endforeach
                @endif
            </td>
            <td> {{date('d M, Y h:i A',strtotime($item->created_at))}}</td>
            <td>{{translate($item['status'] ==1 ? 'active' : 'inactive')}}</td>
        </tr>
    @endforeach
    </thead>
</table>
