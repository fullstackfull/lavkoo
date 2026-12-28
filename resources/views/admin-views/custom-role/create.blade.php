@extends('layouts.admin.app')

@section('title', translate('roles_and_what_they_open'))

@section('content')
    @php
        use App\Services\Staff\DoorsOfTheRoles;

        $doors = DoorsOfTheRoles::doors();
        $asks = session('direction') === 'rtl' ? '؟' : '?';
        $comma = session('direction') === 'rtl' ? '، ' : ', ';
        $search = requestString('searchValue');
    @endphp
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('who_opens_which_door')" :subtitle="translate('employee_Roles') . ': ' . count($roles)">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download" :href="route('admin.custom-role.export', ['searchValue' => request('searchValue')])">{{ translate('export') }}</x-k.button>
                <x-k.button icon="plus" href="#new-role">{{ translate('a_new_role') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <form action="{{ url()->current() }}" method="GET" class="k-search k-corridor__search" role="search">
            <x-k.icon name="search" :size="15" />
            <input id="datatableSearch_" type="search" name="searchValue" class="k-input" placeholder="{{ translate('search_role') }}" aria-label="{{ translate('search_role') }}" value="{{ $search }}">
        </form>

        @if(count($roles)==0)
            <x-k.empty icon="key" :title="$search === '' ? translate('no_role_yet') : translate('no_role_has_this_name')" :text="$search === '' ? translate('write_the_first_role_below') : null" />
        @else
            <ul class="k-corridor">
                @foreach ($roles as $role)
                    @php
                        $reading = DoorsOfTheRoles::readingOf(moduleAccess: $role['module_access']);
                        $count = $people[$role['id']] ?? 0;
                    @endphp
                    <li @class(['is-off' => $role['status'] != 1])>
                        <div class="k-corridor__role">
                            <h2><a dir="auto" href="{{ route('admin.custom-role.update',[$role['id']]) }}">{{ $role['name'] }}</a></h2>
                            <a class="k-corridor__people" href="{{ route('admin.employee.list', ['admin_role_id' => $role['id']]) }}"><x-k.icon name="customers" :size="15" />{{ translate('people_with_this_role') }}: <span class="k-num">{{ $count }}</span></a>
                        </div>
                        <div class="k-corridor__opens">
                            @include('admin-views.custom-role.partials._corridor', ['open' => $reading['open']])
                            <p>
                                {{ $reading['open'] ? implode($comma, array_map(static fn (string $module): string => $doors[$module]['name'], $reading['open'])) : translate('it_opens_no_door_yet') }}
                                @if ($reading['rights'])<span>{{ translate('rights_given_by_name') }}: {{ count($reading['rights']) }}</span>@endif
                            </p>
                        </div>
                        <form action="{{ route('admin.custom-role.employee-role-status') }}" method="post" id="employee-role-status-{{ $role['id'] }}-form" class="no-reload-form">
                            @csrf
                            <input type="hidden" name="id" value="{{ $role['id'] }}">
                            <x-k.step-up :id="'role-status-' . $role['id']" action="role_change" :form="'employee-role-status-' . $role['id'] . '-form'" dialog />
                            <label class="switcher" for="employee-role-status-{{ $role['id'] }}">
                                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="employee-role-status-{{ $role['id'] }}" {{ $role['status'] == 1?'checked':''}}
                                       aria-label="{{ translate('status') }}: {{ $role['name'] }}"
                                       data-modal-type="input-change-form"
                                       data-modal-form="#employee-role-status-{{ $role['id'] }}-form"
                                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/employee-on.png') }}"
                                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/employee-off.png') }}"
                                       data-on-title="{{ translate('open_the_doors_of_this_role') . ' ' . $role['name'] . $asks }}"
                                       data-off-title="{{ translate('shut_the_doors_of_this_role') . ' ' . $role['name'] . $asks }}"
                                       data-on-message="<p>{{ translate('when_the_status_is_enabled_employees_can_access_the_system_to_perform_their_responsibilities') }}</p>"
                                       data-off-message="<p>{{ translate('when_the_status_is_disabled_employees_cannot_access_the_system_to_perform_their_responsibilities') }}</p>@if ($count)<p>{{ translate('people_with_this_role') }}: {{ $count }}</p>@endif"
                                       data-on-button-text="{{ translate('turn_on') }}"
                                       data-off-button-text="{{ translate('turn_off') }}">
                                <span class="switcher_control"></span>
                            </label>
                        </form>
                        <div class="k-table__actions">
                            <a href="{{ route('admin.custom-role.update',[$role['id']]) }}" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}: {{ $role['name'] }}"><x-k.icon name="edit" :size="16" /></a>
                            <a href="javascript:" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data-without-form" data-action="{{ route('admin.custom-role.delete') }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}: {{ $role['name'] }}" data-id="{{ $role['id'] }}">
                                <x-k.icon name="trash" :size="16" />
                                <x-k.step-up :id="'role-delete-' . $role['id']" action="role_change" dialog />
                            </a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <x-k.bench class="k-joining" id="new-role">
            <form id="submit-create-role" method="post" action="{{ route('admin.custom-role.store') }}"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate data-k-first-what-is-wrong data-k-rights>
                @csrf
                <x-k.part :title="translate('a_new_role')" :lead="translate('name_it_after_the_work_not_after_the_person')">
                    <x-k.field class="k-joining__name" :label="translate('role_name')" for="name" required>
                        <input type="text" name="name" class="form-control" id="name" value="{{ old('name') }}" data-required-msg="{{translate('name_field_is_required')}}" placeholder="{{ translate('for_example_the_order_desk') }}" required>
                    </x-k.field>
                </x-k.part>
                @include('admin-views.custom-role.partials._rights', ['held' => (array) old('modules', [])])
                <x-k.step-up id="role-add" action="role_change" class="k-own-word" />
                <x-k.save making>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('add_this_role') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('what_this_role_opens')">@include('admin-views.custom-role.partials._plate', ['held' => (array) old('modules', [])])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/user-management/custom-role.js') }}"></script>
@endpush
