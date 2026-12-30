@extends('layouts.front-end.app')

@section('title', translate('download_Digital_Product'))

@push('css_or_js')
    @if (\App\Services\Seo\PictureOnASharedLink::isTheUploadedLogo($robotsMetaContentData ?? $web_config['default_meta_content'] ?? null))
        <meta property="og:image" content="{{$web_config['web_logo']['path'] ?? ''}}"/>
        <meta property="og:title" content="{{$web_config['company_name']}} "/>
        <meta property="og:url" content="{{url()->current()}}">
        <meta property="og:description" content="{{ $web_config['meta_description'] }}">
        <meta property="twitter:image" content="{{getStorageImages(path: $web_config['web_logo'])}}"/>
        <meta property="twitter:card" content="summary_large_image"/>
        <meta property="twitter:title" content="{{$web_config['company_name']}}"/>
        <meta property="twitter:url" content="{{url()->current()}}">
        <meta property="twitter:description" content="{{ $web_config['meta_description'] }}">
    @endif
@endpush

@section('content')
    <x-lk.area name="orders" />
    <?php
    $files = [];
    foreach ($orderDetails ?? [] as $orderDetail) {
        $productDetails = $orderDetail->productSnapshot();
        $isUploaded = ($productDetails['digital_product_type'] ?? '') == 'ready_product' || (($productDetails['digital_product_type'] ?? '') == 'ready_after_sell' && $orderDetail->digital_file_after_sell);
        $files[$orderDetail->id] = $isUploaded ? app(\App\Services\DigitalFileAddressService::class)->answerForTheBuyer(orderDetail: $orderDetail) : null;
    }
    $isAFileThere = collect($files)->contains('status', 200);
    ?>
    @if(auth('customer')->check())
        @php($whereToWriteToUs = route('account-tickets'))
    @else
        @php($whereToWriteToUs = route('customer.auth.login'))
    @endif
    <div class="container py-2 py-md-4 lk-orders-page">
        <x-lk.trail :to="[translate('download_your_product') => null]" />
        <section class="lk-stage lk-locker" data-lk-scheme="dark">
            <div class="lk-locker__said">
                <h1 class="lk-where__now">{{ translate(match (true) { $isAFileThere => 'here_is_what_you_bought_to_read_on_a_screen', isset($order) => 'we_found_your_order', default => 'your_files_lie_here_for_you' }) }}</h1>
                @unless(isset($order))
                    <p>{{ translate('write_the_number_on_the_receipt_and_the_e_mail_you_gave_at_the_till') }}</p>
                @endunless
                <form action="{{ route('digital-product-download-pos.index') }}" method="get" class="lk-lookup">
                    <x-lk.field :label="translate('order_number')" for="locker-order-id">
                        <input id="locker-order-id" type="text" inputmode="numeric" name="order_id" value="{{ request('order_id') }}" autocomplete="off" required>
                    </x-lk.field>
                    <x-lk.field :label="translate('email_address')" for="locker-email">
                        <input id="locker-email" type="email" name="email" value="{{ request('email') }}" autocomplete="email" required>
                    </x-lk.field>
                    <x-lk.button :kind="isset($order) ? 'line' : 'main'" type="submit" class="lk-lookup__send">{{ translate(isset($order) ? 'look_again' : 'show_my_files') }}</x-lk.button>
                </form>
                @if(!isset($order) && request()->filled('order_id'))
                    <x-lk.notice kind="wrong" :title="translate('we_found_no_order_with_this_number_and_e_mail')"><p>{{ translate('look_at_both_again_they_stand_on_the_receipt') }}</p></x-lk.notice>
                @endif
            </div>
            <x-lk.scene :name="isset($order) ? 'parcel_open' : 'parcel'" :height="220" class="lk-locker__scene" />
        </section>

        @if(isset($orderDetails))
            @if($isDigitalProductExist != 0)
                @if($isDigitalProductReadyCount == 0)
                    <x-lk.notice kind="warning" class="lk-locker__wait" :title="translate('the_shop_has_not_uploaded_the_file_yet')">
                        <p>{{ translate('come_back_here_with_the_same_number_and_e_mail_and_it_will_be_waiting_for_you') }}</p>
                        <x-lk.button small :href="$whereToWriteToUs">{{ translate('Open_Support_Ticket') }}</x-lk.button>
                    </x-lk.notice>
                @else
                    <section class="lk-pane lk-things">
                        <div class="lk-pane__head"><h2 class="lk-pane__title">{{ translate('order') }} <bdi>#{{ $order['id'] }}</bdi></h2></div>
                        <ul>
                            @foreach($orderDetails as $orderDetail)
                                @php($productDetails = $orderDetail->productSnapshot())
                                @continue(($orderDetail->product?->product_type ?? ($productDetails['product_type'] ?? null)) != 'digital')
                                <?php
                                $isTheFileThere = in_array($productDetails['digital_product_type'] ?? '', ['ready_product', 'ready_after_sell']);
                                $isUploaded = ($productDetails['digital_product_type'] ?? '') == 'ready_product' || $orderDetail->digital_file_after_sell;
                                ?>
                                <li class="lk-thing">
                                    <x-lk.arch class="lk-thing__photo" :src="getStorageImages(path: $orderDetail->productAllStatus?->thumbnail_full_url, type: 'product')" :width="168" :height="210" />
                                    <div class="lk-thing__said">
                                        @if($orderDetail->product?->status)
                                            <a class="lk-thing__name" dir="auto" href="{{ route('product', $orderDetail->product->slug) }}">{{ $orderDetail->product->name }}</a>
                                        @else
                                            <b class="lk-thing__name" dir="auto">{{ $orderDetail->product?->name ?? $productDetails['name'] }}</b>
                                        @endif
                                        @if(!$orderDetail->isOfAPaidOrder())
                                            <p class="lk-state is-waiting"><x-lk.icon name="hourglass" />{{ translate('Payment_must_be_confirmed_first') }}</p>
                                        @elseif($isTheFileThere && $isUploaded && $files[$orderDetail->id]['status'] != 200)
                                            <p>{{ translate('this_file_can_not_be_opened_write_to_us_and_we_send_it_to_you') }}</p>
                                        @elseif($isTheFileThere && !$isUploaded)
                                            <p class="lk-state is-waiting"><x-lk.icon name="hourglass" />{{ translate('the_shop_has_not_uploaded_the_file_yet') }}</p>
                                        @endif
                                    </div>
                                    @if($isTheFileThere && $isUploaded && $orderDetail->isOfAPaidOrder())
                                        <div class="lk-thing__sum">
                                            @if ($files[$orderDetail->id]['status'] == 200)
                                                <x-lk.button kind="main" icon="download" class="getDownloadFileUsingFileUrl" data-file-path="{{ $files[$orderDetail->id]['path'] }}">{{ translate('download') }}</x-lk.button>
                                            @else
                                                <x-lk.button icon="ticket" :href="$whereToWriteToUs">{{ translate('Open_Support_Ticket') }}</x-lk.button>
                                            @endif
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @else
                <x-lk.notice class="lk-locker__wait"><p>{{ translate('you_have_no_digital_products_in_your_order') }}</p></x-lk.notice>
            @endif
        @endif
    </div>
@endsection
