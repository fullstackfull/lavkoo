@extends('layouts.admin.app')

@section('title', translate('details_of') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('details_of') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name']" :back="route('admin.delivery-man.list')" :backLabel="translate('delivery_men')" />
        <x-k.bench class="k-joining">
            <form action="{{ route('admin.delivery-man.update', [$deliveryMan['id']]) }}" method="post" id="update-delivery-man-form" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation form-advance-file-validation" novalidate data-k-first-what-is-wrong>
                @csrf
                @include('admin-views.delivery-man.partials._sheet')
                <x-k.step-up id="delivery-man-update" class="k-own-word" />
                <x-k.save>
                    <button type="reset" id="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="update-delivery-man-form" data-redirect-route="{{ route('admin.delivery-man.list') }}"
                            data-message="{{ translate('want_to_update_this_delivery_man') . (session('direction') === 'rtl' ? '؟' : '?') }}">{{ translate('save_Changes') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('the_pass_they_wear')">@include('admin-views.delivery-man.partials._pass-printing')</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection
