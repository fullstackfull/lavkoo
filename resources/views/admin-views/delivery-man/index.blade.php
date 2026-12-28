@extends('layouts.admin.app')

@section('title', translate('add_new_delivery_man'))

@section('content')
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_new_delivery_man')" :back="route('admin.delivery-man.list')" :backLabel="translate('delivery_men')" />
        <x-k.bench class="k-joining">
            <form action="{{route('admin.delivery-man.add') }}" method="post" id="add-delivery-man-form" enctype="multipart/form-data"
                  class="k-pane k-sheet form-advance-validation form-advance-file-validation" novalidate="novalidate" data-k-first-what-is-wrong>
                @csrf
                @include('admin-views.delivery-man.partials._sheet', ['deliveryMan' => null])
                <x-k.step-up id="delivery-man-add" class="k-own-word" />
                <x-k.save making>
                    <button type="reset" id="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="add-delivery-man-form" data-redirect-route="{{ route('admin.delivery-man.list') }}"
                            data-message="{{ translate('the_rider_can_sign_in_to_the_app_at_once') }}">{{ translate('take_on_the_rider') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('the_pass_that_is_being_printed')">@include('admin-views.delivery-man.partials._pass-printing', ['deliveryMan' => null])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection
