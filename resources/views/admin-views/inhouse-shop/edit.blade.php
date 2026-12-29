@extends('layouts.admin.app')

@section('title', translate('Edit_Shop'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Edit_Shop')" :subtitle="translate('the_name_and_pictures_of_the_shop_the_details_of_the_company_stand_apart_from_them')" :back="route('admin.business-settings.inhouse-shop')" :backLabel="translate('back_to_shop_settings')" />

        @include('admin-views.inhouse-shop._inhouse-shop-menu')

        <x-k.bench>
            <form action="{{ route('admin.business-settings.inhouse-shop') }}" method="post" enctype="multipart/form-data" class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                @csrf
                <x-k.part :title="translate('on_the_board')" :lead="translate('what_customers_read_above_the_door')">
                    <div class="k-fields k-part__fields">
                        <x-k.field :label="translate('Shop Name')" for="shop-name" required>
                            <input type="text" id="shop-name" value="{{getInHouseShopConfig('name')}}" class="form-control" name="name" dir="auto" placeholder="{{ translate('Enter_shop_name') }}" required data-required-msg="{{ translate('shop_name_field_is_required')}}">
                        </x-k.field>
                        <x-k.field :label="translate('Contact')" for="shop-contact" required>
                            <input type="tel" id="shop-contact" value="{{getInHouseShopConfig('contact')}}" class="form-control" name="contact" required data-required-msg="{{ translate('contact_field_is_required')}}" placeholder="{{ translate('Enter contact number') }}">
                        </x-k.field>
                        <x-k.field :label="translate('Address')" for="shop-address" required class="is-whole">
                            <textarea name="address" id="shop-address" rows="2" class="form-control" dir="auto" placeholder="{{ translate('Enter address') }}" required data-required-msg="{{ translate('address_field_is_required')}}">{{getInHouseShopConfig('address')}}</textarea>
                        </x-k.field>
                    </div>
                </x-k.part>
                <x-k.part :title="translate('Logo and Cover')" :lead="translate('the_logo_hangs_on_the_board_and_the_cover_fills_the_window')">
                    <div class="k-front__pictures">
                        @include('admin-views.inhouse-shop.partials._shop_logo')
                        @include('admin-views.inhouse-shop.partials._shop_cover')
                    </div>
                </x-k.part>
                <x-k.save>
                    <x-k.button type="reset" id="custom-reset-btn">{{ translate('reset') }}</x-k.button>
                    <x-k.button type="submit" variant="primary">{{ translate('save_information') }}</x-k.button>
                </x-k.save>
            </form>
            <x-slot:side>
                <x-k.look>
                    @include('admin-views.inhouse-shop.partials._front', ['state' => $temporaryClose['status'] == 1 ? 'closed' : 'open', 'editing' => true])
                </x-k.look>
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/inhouse-shop.js') }}"></script>
@endpush
