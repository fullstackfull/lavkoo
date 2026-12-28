@extends('layouts.admin.app')

@section('title', translate('take_on_somebody_new'))

@section('content')
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('take_on_somebody_new')" :back="route('admin.employee.list')" :backLabel="translate('employees')" />
        <x-k.bench class="k-joining">
            <form action="{{route('admin.employee.add-new-post') }}" method="post" enctype="multipart/form-data" class="k-pane k-sheet form-advance-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-first-what-is-wrong>
                @csrf
                @include('admin-views.employee.partials._sheet', ['employee' => null, 'roles' => $employee_roles, 'markets' => null])
                <x-k.step-up id="employee-add" action="role_change" class="k-own-word" />
                <x-k.save making>
                    <button type="reset" id="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('take_them_on') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('what_they_will_open')">@include('admin-views.employee.partials._door-plate', ['employee' => null])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/backend/admin/js/user-management/employee.js') }}"></script>
@endpush
