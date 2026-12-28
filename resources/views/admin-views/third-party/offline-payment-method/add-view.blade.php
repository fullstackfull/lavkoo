@extends('layouts.admin.app')

@section('title', translate('add_Offline_Payment_Method'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('add_Offline_Payment_Method')" :back="route('admin.third-party.offline-payment-method.index')" :backLabel="translate('Back_to_Offline_Payment_Mathods')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="info" data-bs-toggle="modal" data-bs-target="#getInformationModal">{{ translate('how_a_transfer_goes') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.bench class="k-transfer-bench">
            <form action="{{ route('admin.third-party.offline-payment-method.add') }}" method="POST" id="payment-method-offline" class="k-pane k-sheet" novalidate>
                @csrf
                @include('admin-views.third-party.offline-payment-method._fields')
            </form>
            <x-slot:side><x-k.look>@include('admin-views.third-party.offline-payment-method._slip', ['name' => '', 'told' => [], 'asked' => []])</x-k.look></x-slot:side>
        </x-k.bench>
    </div>

    <x-k.dialog id="getInformationModal" scene="receipt" :title="translate('how_a_transfer_goes')">
        <div class="modal-body">
            <x-k.story>
                <x-k.moment icon="edit" :name="translate('you_write_your_account')">{{ translate('you_can_add_one_or_more_offline_payment_methods_for_your_customers') }}. {{ translate('click') }} “{{ translate('Save_Information') }}” {{ translate('to_save_the_changes.') }}</x-k.moment>
                <x-k.moment icon="bank" :name="translate('the_customer_chooses_and_transfers')">{{ translate('when_a_customer_chooses_the_‘Offline Payment’_during_checkout_and_chooses_their_favorite_payment_method,_they_must_fill-up_all_the_required_information_to_confirm_payment') }}.</x-k.moment>
                <x-k.moment icon="search" :name="translate('you_find_the_money')">{{ translate('to_review_offline_payment:_Go_to_Order_Details_page_>_view_Payment_Information_>_Match_the_payment_information') }}.</x-k.moment>
                <x-k.moment icon="check" :name="translate('you_confirm_the_payment')">{{ translate('later_admin_will_review_the_offline_payment_manually_to_confirm_order_by_changing_the_Order_&_Payment_Status_from_order_details_page') }}.</x-k.moment>
            </x-k.story>
        </div>
        <div class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></div>
    </x-k.dialog>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/third-party/offline-payment.js') }}"></script>
@endpush
