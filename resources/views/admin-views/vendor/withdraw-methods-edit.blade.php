@extends('layouts.admin.app')

@section('title', translate('change_a_way_of_being_paid'))

@section('content')
    <x-k.area name="shops" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('change_a_way_of_being_paid')" :back="route('admin.third-party.withdraw-method.list')" :backLabel="translate('withdrawal_Methods')" />

        <x-k.bench class="k-asking-bench">
            <form action="{{route('admin.third-party.withdraw-method.update')}}" method="POST" class="k-pane k-sheet" novalidate="novalidate">
                @csrf
                <input type="hidden" value="{{$withdrawalMethod['id']}}" name="id">
                @include('admin-views.vendor.partials._payout-fields', ['method' => $withdrawalMethod])
            </form>
            <x-slot:side><x-k.look :title="translate('the_form_as_the_shop_sees_it')">@include('admin-views.vendor.partials._payout-form', ['name' => $withdrawalMethod['method_name'], 'lines' => $withdrawalMethod['method_fields'], 'for' => '', 'first' => $withdrawalMethod['is_default'] == 1])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection
