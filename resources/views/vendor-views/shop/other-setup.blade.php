<?php
$minimumOrderAmountStatus = getWebConfig(name: 'minimum_order_amount_status');
$minimumOrderAmountByVendor = getWebConfig(name: 'minimum_order_amount_by_seller');
$freeDeliveryStatus = getWebConfig(name: 'free_delivery_status');
$freeDeliveryResponsibility = getWebConfig(name: 'free_delivery_responsibility');
?>

@extends('layouts.vendor.app')

@section('title', translate('Other_Setup'))

@section('content')
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Other_Setup')" />
        @include('vendor-views.shop.inline-menu')

        <form action="{{ route('vendor.shop.update-other-settings') }}" method="post" enctype="multipart/form-data" class="k-small-print form-advance-validation  form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-bench>
            @csrf
            <div class="k-small-print__asks">
                @if ($minimumOrderAmountStatus && $minimumOrderAmountByVendor)
                    <section>
                        <x-k.scene name="bag_full" :height="104" />
                        <div>
                            <h2><label for="minimum_order_amount">{{ translate('how_much_must_an_order_come_to_at_least') }}</label></h2>
                            <span class="k-unit"><input type="number" step="any" class="form-control w-100" id="minimum_order_amount" name="minimum_order_amount" min="0"
                                value="{{ usdToDefaultCurrency(amount: $vendor->minimum_order_amount) ?? 0 }}" placeholder="0"><span class="k-unit__of">{{ getCurrencySymbol() }}</span></span>
                            <p>{{ translate('a_smaller_basket_with_your_goods_cannot_be_ordered') }}</p>
                        </div>
                    </section>
                @endif

                @if ($freeDeliveryStatus && $freeDeliveryResponsibility == 'seller')
                    <section>
                        <x-k.scene name="van" :height="104" />
                        <div>
                            <h2><label for="free-delivery-over-amount">{{ translate('from_which_amount_do_you_pay_the_delivery') }}</label>
                                <label class="switcher" for="free-delivery-status">
                                    <input type="checkbox" class="switcher_input toggle-switch-message"
                                        name="free_delivery_status" id="free-delivery-status" aria-label="{{ translate('free_delivery') }}"
                                        {{ $vendor['free_delivery_status'] == 1 ? 'checked' : '' }}
                                        data-modal-id = "toggle-modal" data-toggle-id = "free-delivery-status"
                                        data-on-title = "{{ asked(translate('want_to_Turn_ON_Free_Delivery')) }}"
                                        data-off-title = "{{ asked(translate('want_to_Turn_OFF_Free_Delivery')) }}"
                                        data-on-message = "<p>{{ translate('from_this_amount_your_customers_pay_nothing_for_the_delivery') }}</p>"
                                        data-off-message = "<p>{{ translate('your_customers_pay_the_delivery_of_every_order') }}</p>">
                                    <span class="switcher_control"></span>
                                </label>
                            </h2>
                            <span class="k-unit"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" class="form-control" name="free_delivery_over_amount"
                                id="free-delivery-over-amount" min="0" placeholder="0"
                                value="{{ usdToDefaultCurrency($vendor['free_delivery_over_amount']) ?? 0 }}"><span class="k-unit__of">{{ getCurrencySymbol() }}</span></span>
                            <p>{{ translate('from_this_amount_your_customers_pay_nothing_for_the_delivery') }}</p>
                        </div>
                    </section>
                @endif

                <section>
                    <x-k.scene name="bottle_low" :height="104" />
                    <div>
                        <h2><label for="stock_limit">{{ translate('at_which_quantity_shall_we_tell_you_that_a_product_runs_low') }}</label></h2>
                        <span class="k-unit"><input type="number" class="form-control" id="stock_limit" placeholder="10"
                               value="{{ $vendor?->stock_limit ?? 0 }}" name="stock_limit"><x-k.counted class="k-unit__of" of="piece" field="stock_limit" :count="$vendor?->stock_limit ?? 0" /></span>
                        <p>{{ translate('what_has_this_many_left_or_fewer_stands_among_the_products_that_run_low') }} {{ translate('zero_takes_the_usual_limit_of_the_platform') }}</p>
                    </div>
                </section>
            </div>

    @php
        $certificatePath = null;
        $certificatePathExist = false;

        if (!empty($shop?->tin_certificate)) {
            $certificatePath = dynamicStorage(
                path: 'storage/app/public/shop/documents/' . $shop->tin_certificate,
            );
            $certificatePathExist = file_exists(
                base_path('storage/app/public/shop/documents/' . $shop->tin_certificate),
            );
        }
    @endphp
            <section class="k-tax-paper" id="tax" aria-labelledby="tax-name">
                <div class="k-tax-paper__sheet">
                    <header>
                        <h2 id="tax-name">{{ translate('TIN_Certificate') }}</h2>
                        <p>{{ translate('provide_your_business_tax_id_and_related_information_for_taxpayer_verification') }}.</p>
                    </header>
                    <x-k.field :label="translate('taxpayer_identification_number(TIN)')" for="tax_identification_number">
                        <input type="text" class="form-control" name="tax_identification_number" id="tax_identification_number" autocomplete="off"
                            value="{{ $shop?->tax_identification_number }}" placeholder="{{ translate('type_your_TIN_number') }}">
                    </x-k.field>
                    <x-k.field :label="translate('valid_until')" for="tin_expire_date">
                        <input type="date" name="tin_expire_date" id="tin_expire_date" class="form-control" data-k-day="{{ translate('not_known_yet') }}"
                            value="{{ $shop?->tin_expire_date ? \Carbon\Carbon::parse($shop->tin_expire_date)->format('Y-m-d') : '' }}">
                    </x-k.field>
                    @if ($shop?->tax_identification_number && $shop?->tin_expire_date)
                        @php $isOver = \Carbon\Carbon::parse($shop->tin_expire_date)->endOfDay()->isPast(); @endphp
                        <p class="k-tax-paper__stamp{{ $isOver ? ' is-over' : '' }}">{{ $isOver ? translate('expired') : translate('valid') }}</p>
                    @endif
                </div>

                <div class="k-tax-paper__clipped document-upload-container">
                    <header>
                        <h3>{{ translate('the_paper_itself') }}</h3>
                        <button type="button" id="tin-certificate-edit-btn" class="k-round"
                            data-warning-text="{{ asked(translate('are_you_going_to_delete_the_old_file_and_upload_a_new_one')) }}" aria-label="{{ translate('change_the_file') }}" data-k-tip="{{ translate('change_the_file') }}">
                            <x-k.icon name="edit" :size="17" />
                        </button>
                        @if ($certificatePathExist)
                            <button type="button" class="k-round doc_download_btn" aria-label="{{ translate('download') }}" data-k-tip="{{ translate('download') }}">
                                <x-k.icon name="download" :size="17" />
                            </button>
                        @endif
                    </header>
                    <div class="document-file-assets"
                        data-picture-icon="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/picture.svg') }}"
                        data-document-icon="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/document.svg') }}"
                        data-blank-thumbnail="{{ dynamicAsset(path: 'public/assets/back-end/img/file-placeholder.png') }}">
                    </div>
                    <div class="document-existing-file" data-file-url="" data-file-name="" data-file-type=""></div>
                    <div class="document-upload-wrapper doc-upload-wrapper" {!! $certificatePathExist ? 'style="display: none"' : '' !!}>
                        <input type="file" data-picture="tax_certificate" name="tin_certificate" class="document_input" aria-label="{{ translate('TIN_Certificate') }}"
                               data-max-size="{{ getFileUploadMaxSize(type: 'file') }}"
                               data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_').' '.getFileUploadMaxSize(type: 'file').' '.'MB' }}"
                               accept=".pdf, .doc, .docx, .jpg, application/msword, application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/pdf">
                        <div class="textbox">
                            <x-k.icon name="upload" :size="26" />
                            <p>{{ translate('select_a_file_or') }} <b>{{ translate('drag_and_drop_here') }}</b></p>
                        </div>
                    </div>
                    @if ($certificatePathExist)
                        <div class="pdf-single" data-file-name="{{ $shop?->tin_certificate }}" data-file-url="{{ $certificatePath }}">
                            <div class="pdf-frame">
                                <canvas class="pdf-preview d--none"></canvas>
                                <img class="pdf-thumbnail" alt="" src="{{ preg_match('/\.(jpe?g|png|webp)$/i', (string) $shop?->tin_certificate) ? $certificatePath : dynamicAsset(path: 'public/assets/back-end/img/icons/document.svg') }}">
                            </div>
                            <div class="overlay">
                                <div class="pdf-info">
                                    <img src="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/document.svg') }}" width="34" alt="">
                                    <div class="file-name-wrapper">
                                        <span class="file-name">{{ $shop?->tin_certificate }}</span>
                                        <span class="opacity-50">{{ translate('Click_to_view_the_file') }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                    <x-media-guide for="tax_certificate" />
                </div>
            </section>

            <x-k.save>
                <a href="{{ route('vendor.shop.other-setup') }}" class="k-btn k-btn--secondary is-undo">{{ translate('Reset') }}</a>
                <x-k.button type="submit" variant="primary">{{ translate('Save_information') }}</x-k.button>
            </x-k.save>
        </form>
    </div>
    @include('layouts.vendor.partials.offcanvas._shop-other-setup')
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/vendor/js/business-settings/shop-settings.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/pdf-worker.min.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/file-upload/multiple-document-upload.js') }}"></script>
@endpush
