@extends('layouts.admin.app')

@section('title', translate('coupon_update'))

@section('content')
    <x-k.area name="offers" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('coupon_update')" :subtitle="$coupon['code']" :back="route('admin.coupon.add')" :back-label="translate('coupons')" />
        <x-k.bench>
            <form action="{{route('admin.coupon.update',[$coupon['id']]) }}" method="POST" novalidate="novalidate" id="coupon-add-ajax-submit" class="k-pane k-sheet">
                @csrf
                @include('admin-views.coupon.partials._fields')
            </form>
            <x-slot:side>@include('admin-views.coupon.partials._ticket')</x-slot:side>
        </x-k.bench>
    </div>
@endsection
