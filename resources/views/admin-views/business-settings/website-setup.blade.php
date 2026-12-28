@extends('layouts.admin.app')

@section('title', translate('Website_Setup'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')

        <div data-k-bench>
            @include('admin-views.business-settings.partials._face')

            <form action="{{ route('admin.business-settings.website-setup') }}" method="POST" enctype="multipart/form-data" id="website-setup-form-element" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                @csrf
                @include('admin-views.business-settings.website-setup._marks')
                @include('admin-views.business-settings.website-setup._colours-and-apps')
            </form>
        </div>
    </div>
    @include("layouts.admin.partials.offcanvas._website-setup")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/business-settings.js') }}"></script>
@endpush
