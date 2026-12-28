@extends('layouts.vendor.app')

@section('title', translate('details_of') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    <x-k.area name="team" script />
    <x-k.area name="shop-riders" />
    @include('partials._scooter-mould')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('details_of') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name']" :back="route('vendor.delivery-man.wallet.index', ['id' => $deliveryMan['id']])" :backLabel="translate('their_file')" />
        <x-k.bench class="k-joining">
            <form action="{{ route('vendor.delivery-man.update',[$deliveryMan['id']]) }}" method="post" id="update-delivery-man-form" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation" novalidate="novalidate" data-k-first-what-is-wrong>
                @csrf
                @include('admin-views.delivery-man.partials._sheet')
                <x-k.save>
                    <button type="reset" id="reset" class="k-btn k-btn--ghost">{{translate('reset')}}</button>
                    <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="update-delivery-man-form" data-redirect-route="{{route('vendor.delivery-man.list')}}"
                            data-message="{{ translate('want_to_update_this_delivery_man') . (session('direction') === 'rtl' ? '؟' : '?') }}">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('what_your_customers_will_see')">@include('vendor-views.delivery-man.partials._as-the-customer-sees')</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script_2')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/spartan-multi-image-picker/spartan-multi-image-picker-min.js') }}"></script>
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/deliveryman.js')}}"></script>
@endpush
