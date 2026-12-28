@extends('layouts.vendor.app')

@section('title', translate('add_new_delivery_man'))

@section('content')
    <x-k.area name="team" script />
    <x-k.area name="shop-riders" />
    @include('partials._scooter-mould')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_new_delivery_man')" :back="route('vendor.delivery-man.list')" :backLabel="translate('delivery_men')" />
        <x-k.bench class="k-joining">
            <form action="{{route('vendor.delivery-man.index')}}" method="post" enctype="multipart/form-data" id="add-delivery-man-form"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation" novalidate="novalidate" data-k-first-what-is-wrong>
                @csrf
                @include('admin-views.delivery-man.partials._sheet', ['deliveryMan' => null])
                <x-k.save making>
                    <button type="reset" id="reset" class="k-btn k-btn--ghost">{{translate('reset')}}</button>
                    <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="add-delivery-man-form" data-redirect-route="{{route('vendor.delivery-man.list')}}"
                            data-message="{{ translate('the_rider_can_sign_in_to_the_app_at_once') }}">{{ translate('take_on_the_rider') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('what_your_customers_will_see')">@include('vendor-views.delivery-man.partials._as-the-customer-sees', ['deliveryMan' => null])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script_2')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/spartan-multi-image-picker/spartan-multi-image-picker-min.js') }}"></script>
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/deliveryman.js')}}"></script>
@endpush
