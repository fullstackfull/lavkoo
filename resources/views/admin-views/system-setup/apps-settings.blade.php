@extends('layouts.admin.app')

@section('title', translate('app_settings'))

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('app_settings')" :subtitle="translate('an_app_older_than_the_version_written_here_shows_only_the_way_to_the_store')" />
        @include('admin-views.system-setup.system-settings-inline-menu')

        <div class="k-gates">
            @include('admin-views.system-setup.partials._gate-of-an-app', [
                'type' => 'user_app_version_control', 'app' => translate('customer_app'), 'whose' => translate('every_customer_who_shops_on_a_phone'), 'scene' => 'bag_full',
                'control' => $userAppVersionControl, 'canBeSwitchedOff' => true,
            ])
            @include('admin-views.system-setup.partials._gate-of-an-app', [
                'type' => 'seller_app_version_control', 'app' => translate('vendor_app'), 'whose' => translate('vendors_and_their_staff'), 'scene' => 'shelf',
                'control' => $sellerAppVersionControl, 'canBeSwitchedOff' => false,
            ])
            @include('admin-views.system-setup.partials._gate-of-an-app', [
                'type' => 'delivery_man_app_version_control', 'app' => translate('app_of_the_couriers'), 'whose' => translate('who_brings_the_parcels'), 'scene' => 'van',
                'control' => $deliverymanAppVersionControl, 'canBeSwitchedOff' => false,
            ])
        </div>
    </div>
    @include("layouts.admin.partials.offcanvas._app-settings")
@endsection
