@extends('layouts.admin.app')

@section('title', translate('role') . ' ' . $role['name'])

@section('content')
    @php $held = array_values(array_filter((array) json_decode((string) $role['module_access'], true), is_string(...))); @endphp
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('role') . ' ' . $role['name']" :subtitle="$people ? translate('a_change_reaches_everybody_with_this_role_at_once') . ': ' . $people : translate('nobody_has_this_role_yet')"
                         :back="route('admin.custom-role.create')" :backLabel="translate('roles_and_permissions')" />
        <x-k.bench class="k-joining">
            <form id="submit-create-role" action="{{ route('admin.custom-role.update',[$role['id']]) }}" method="post" class="k-pane k-sheet" novalidate data-k-first-what-is-wrong data-k-rights>
                @csrf
                <input type="hidden" name="id" value="{{ $role['id'] }}">
                <x-k.part :title="translate('name_of_the_role')" :lead="translate('name_it_after_the_work_not_after_the_person')">
                    <x-k.field class="k-joining__name" :label="translate('role_name')" for="name" required>
                        <input type="text" name="name" value="{{ $role['name'] }}" class="form-control" id="name" data-required-msg="{{translate('name_field_is_required')}}" placeholder="{{ translate('for_example_the_order_desk') }}" required>
                    </x-k.field>
                </x-k.part>
                @include('admin-views.custom-role.partials._rights')
                <x-k.step-up id="role-update" action="role_change" class="k-own-word" />
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('what_this_role_opens')">@include('admin-views.custom-role.partials._plate')</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/user-management/custom-role.js') }}"></script>
@endpush
