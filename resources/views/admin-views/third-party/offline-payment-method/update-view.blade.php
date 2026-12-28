@extends('layouts.admin.app')

@section('title', translate('edit_Offline_Payment_Method'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$method['method_name']" :back="route('admin.third-party.offline-payment-method.index')" :backLabel="translate('Back_to_Offline_Payment_Mathods')">
            <x-slot:actions>
                <x-k.badge :tone="$method['status'] == 1 ? 'success' : 'neutral'">{{ $method['status'] == 1 ? translate('shown_to_customers') : translate('hidden_from_customers') }}</x-k.badge>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-payment-method-menu')

        <x-k.bench class="k-transfer-bench">
            <form action="{{ route('admin.third-party.offline-payment-method.update',[$method['id']]) }}" method="POST" id="payment-method-offline" class="k-pane k-sheet form-advance-validation form-advance-inputs-validation">
                @csrf
                <input type="hidden" name="id" value="{{ $method['id'] }}">
                @include('admin-views.third-party.offline-payment-method._fields')
            </form>
            <x-slot:side><x-k.look>@include('admin-views.third-party.offline-payment-method._slip', ['name' => $method['method_name'], 'told' => $method['method_fields'], 'asked' => $method['method_informations']])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/third-party/offline-payment.js') }}"></script>
@endpush
