@extends('layouts.admin.app')

@section('title', translate('product_settings'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')

        <form id="product-settings-form" class="k-openform" data-k-bench action="{{ route('admin.business-settings.product-settings.index') }}" method="post" enctype="multipart/form-data">
            @csrf
            @include('admin-views.business-settings.product-settings._page-of-a-product')
            @include('admin-views.business-settings.product-settings._shelf-and-approval')
            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('Reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('Save_Information') }}</button>
            </x-k.save>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._product-settings")
@endsection
