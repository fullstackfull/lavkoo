@extends('layouts.front-end.app')

@section('title',translate('refund_request'))

@push('css_or_js')
    <link href="{{theme_asset(path: 'public/assets/back-end/css/tags-input.min.css')}}" rel="stylesheet">
    <link href="{{ theme_asset(path: 'public/assets/select2/css/select2.min.css')}}" rel="stylesheet">
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    <x-lk.area name="orders" />
    <div class="container pb-5 mb-2 mb-md-4 mt-3 rtl text-align-direction">
        <div class="row g-3">

            @include('web-views.partials._profile-aside')

            @php($product = App\Models\Product::find($order_details->product_id))
            @php($order = App\Models\Order::find($order_details->order_id))
            <section class="col-lg-9 col-md-8">
                @php($refundDetailsSummery = \App\Utils\OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details['id']))
                <h1 class="lk-refund__title">{{ translate('refund_request') }}</h1>
                <div class="lk-refund">
                    <div class="lk-refund__what">
                        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}"
                             alt="{{ translate('product') }}" width="96" height="96">
                        <div>
                            <h2>{{ $product['name'] }}</h2>
                            @if ($order_details->variant)
                                <p>{{ translate('variant') }}: {{ $order_details->variant }}</p>
                            @endif
                            <p>{{ translate('QTY') }}: {{ $order_details->qty }}</p>
                        </div>
                    </div>

                    <dl class="lk-refund__sum">
                        @foreach ([
                            [translate('price'), $order_details->price],
                            [translate('discount'), $order_details->discount],
                            [translate('tax'), $order_details->tax],
                            [translate('subtotal'), $refundDetailsSummery['sub_total']],
                            [translate('Coupon_Discount'), $refundDetailsSummery['coupon_discount']],
                            [translate('Referral_Discount'), $refundDetailsSummery['referral_discount']],
                            [translate('Total_Refundable_Amount'), $refundDetailsSummery['total_refundable_amount']],
                        ] as [$label, $amount])
                            <div>
                                <dt>{{ $label }}</dt>
                                <dd>{{ webCurrencyConverter(amount: $amount) }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <form class="lk-refund__form" action="{{ route('refund-store') }}" method="post"
                          enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="order_details_id" value="{{ $order_details->id }}">
                        <input type="hidden" name="amount" value="{{ $refundDetailsSummery['total_refundable_amount'] }}">
                        <div class="form-group">
                            <label class="input-label" for="refund-reason">{{ translate('refund_reason') }}</label>
                            <textarea class="form-control" id="refund-reason" name="refund_reason" rows="5"
                                      required>{{ old('details') }}</textarea>
                        </div>
                        <div class="form-group">
                            <label>{{ translate('attachment') }}</label>
                            <div class="row coba" data-picture="refund_photo"></div>
                            <x-media-guide for="refund_photo" />
                        </div>
                        <button type="submit" class="btn btn--primary">{{ translate('submit') }}</button>
                    </form>
                </div>
            </section>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{theme_asset(path: 'public/assets/front-end/js/spartan-multi-image-picker.js')}}"></script>
    <script type="text/javascript">
        "use strict";

        $(function () {
            $(".coba").spartanMultiImagePicker({
                fieldName: 'images[]',
                maxCount: 5,
                rowHeight: '150px',
                groupClassName: 'col-md-4',
                maxFileSize: '',
                placeholderImage: {
                    image: '{{theme_asset(path: 'public/assets/front-end/img/image-place-holder.png')}}',
                    width: '100%'
                },
                dropFileLabel: "{{translate('drop_here')}}",
                onAddRow: function (index, file) {
                },
                onRenderedPreview: function (index) {
                },
                onRemoveRow: function (index) {
                },
                onExtensionErr: function (index, file) {
                    toastr.error('{{translate('input_png_or_jpg')}}', {
                        CloseButton: true,
                        ProgressBar: true
                    });
                },
                onSizeErr: function (index, file) {
                    toastr.error('{{translate('file_size_too_big')}}', {
                        CloseButton: true,
                        ProgressBar: true
                    });
                }
            });
        });
    </script>
@endpush
