@extends('layouts.admin.app')

@section('title', translate('add_a_way_of_being_paid'))

@section('content')
    <x-k.area name="shops" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_a_way_of_being_paid')" :back="route('admin.third-party.withdraw-method.list')" :backLabel="translate('withdrawal_Methods')" />

        <x-k.bench class="k-asking-bench">
            <form action="{{route('admin.third-party.withdraw-method.add')}}" method="POST" class="k-pane k-sheet" novalidate="novalidate">
                @csrf
                @include('admin-views.vendor.partials._payout-fields')
            </form>
            <x-slot:side><x-k.look :title="translate('the_form_as_the_shop_sees_it')">@include('admin-views.vendor.partials._payout-form', ['name' => old('method_name', ''), 'lines' => [], 'for' => translate('Vendor')])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection
