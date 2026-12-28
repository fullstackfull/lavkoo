{{-- One person of the house. Expects `employee` with their role, and `markets`. --}}
@php
    $name = $employee['name'];
    $asks = session('direction') === 'rtl' ? '؟' : '?';
    $isMaster = $employee['id'] == 1;
@endphp
<li @class(['k-nameplate', 'is-off' => !$employee->status])>
    <x-k.avatar :name="$name" :src="$employee['image'] ? getStorageImages(path: $employee->image_full_url, type: 'backend-profile') : null" />
    <div class="k-nameplate__said">
        <h3><a dir="auto" href="{{ route('admin.employee.view', ['id' => $employee['id']]) }}">{{ $name }}</a></h3>
        <p>
            @if ($employee->role)<a dir="auto" href="{{ route('admin.custom-role.update', [$employee->role->id]) }}">{{ $employee->role->name }}</a>@else<span class="is-none">{{ translate('role_not_found') }}</span>@endif
            @include('admin-views.employee.partials._markets')
        </p>
        <p class="k-nameplate__reach">
            @if (!empty($employee['phone']))<a dir="ltr" href="tel:{{ $employee['phone'] }}">{{ $employee['phone'] }}</a>@endif
            @if (!empty($employee['email']))<a dir="ltr" class="is-mail" href="mailto:{{ $employee['email'] }}">{{ $employee['email'] }}</a>@endif
        </p>
    </div>
    @unless ($isMaster)
        <form action="{{route('admin.employee.status')}}" method="post" id="employee-id-{{$employee['id']}}-form" class="no-reload-form">
            @csrf
            <input type="hidden" name="id" value="{{$employee['id']}}">
            <x-k.step-up :id="'employee-status-' . $employee['id']" action="role_change" :form="'employee-id-' . $employee['id'] . '-form'" dialog />
            <label class="switcher" for="employee-id-{{$employee['id']}}">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="employee-id-{{$employee['id']}}" {{$employee->status?'checked':''}}
                       aria-label="{{ translate('may_sign_in') }}: {{ $name }}"
                       data-modal-type="input-change-form"
                       data-modal-form="#employee-id-{{$employee['id']}}-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/employee-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/employee-off.png') }}"
                       data-on-title="{{ translate('let_them_sign_in_again') . ' ' . $name . $asks }}"
                       data-off-title="{{ translate('stop_them_from_signing_in') . ' ' . $name . $asks }}"
                       data-on-message="<p>{{translate('if_enabled_this_employee_can_log_in_to_the_system_and_perform_his_role')}}</p>"
                       data-off-message="<p>{{translate('if_disabled_this_employee_can_not_log_in_to_the_system_and_perform_his_role')}}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </form>
        <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{route('admin.employee.update',[$employee['id']])}}" title="{{translate('edit')}}" aria-label="{{ translate('edit') }}: {{ $name }}"><x-k.icon name="edit" :size="16" /></a>
    @endunless
</li>
