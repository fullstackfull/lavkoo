@extends('layouts.admin.app')

@section('title', translate('Delivery_Zone'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')
        @if ($addressZipNotice ?? null)
            @include('admin-views.address.partials._zip-restriction-banner', ['notice' => $addressZipNotice])
        @endif

        @include('admin-views.business-settings.delivery-restriction._countries')
        @include('admin-views.business-settings.delivery-restriction._postcodes')
    </div>

    @include("layouts.admin.partials.offcanvas._delivery-restriction")
@endsection
