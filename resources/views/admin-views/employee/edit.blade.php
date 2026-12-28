@extends('layouts.admin.app')

@section('title', translate('edit') . ' ' . $employee['name'])

@section('content')
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$employee['name']" :subtitle="$employee['status'] ? null : translate('cannot_sign_in_now')" :back="route('admin.employee.view', ['id' => $employee['id']])" :backLabel="translate('what_they_can_do')" />
        <x-k.bench class="k-joining">
            <form action="{{route('admin.employee.update',[$employee['id']])}}" method="post" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-first-what-is-wrong>
                @csrf
                <input type="hidden" name="id" value="{{$employee['id']}}">
                @include('admin-views.employee.partials._sheet', ['roles' => $adminRoles])
                <x-k.step-up id="employee-update" action="role_change" class="k-own-word" />
                <x-k.save>
                    <button type="reset" id="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('what_they_will_open')">@include('admin-views.employee.partials._door-plate')</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/backend/admin/js/user-management/employee.js')}}"></script>
@endpush
