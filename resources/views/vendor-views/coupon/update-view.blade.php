@extends('layouts.vendor.app')

@section('title', translate('coupon_update'))

@section('content')
    <x-k.area name="offers" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('coupon_update')" :subtitle="$coupon['code']" :back="route('vendor.coupon.index')" :back-label="translate('coupons')" />
        <x-k.bench>
            <form action="{{route('vendor.coupon.update',[$coupon['id']]) }}" method="post" class="k-pane k-sheet k-coupon-sheet">
                @csrf
                @include('vendor-views.coupon.partials._fields')
                <x-k.save>
                    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn--primary px-4">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side>@include('vendor-views.coupon.partials._ticket')</x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor/coupon.js') }}"></script>
@endpush
