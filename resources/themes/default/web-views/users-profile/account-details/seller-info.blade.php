@extends('layouts.front-end.app')

@section('title', translate('vendor_info') . ' #' . $order->id)

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')
            <section class="col-lg-9">
                @include('web-views.users-profile.account-details.partial')
                <?php
                $isTheShopsOwner = $order->seller_is == 'seller';
                $isTemporaryClosed = $isTheShopsOwner
                    ? checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $order?->seller?->shop)
                    : checkVendorAbility(type: 'inhouse', status: 'temporary_close');
                $isOnVacation = $isTheShopsOwner
                    ? checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $order?->seller?->shop)
                    : checkVendorAbility(type: 'inhouse', status: 'vacation_status');
                $canChat = !$isTemporaryClosed;
                ?>
                @php($slug = $isTheShopsOwner ? $order?->seller?->shop?->slug : getInHouseShopConfig(key: 'slug'))
                <x-lk.who :photo="getStorageImages(path: $isTheShopsOwner ? $order?->seller?->shop?->image_full_url : getInHouseShopConfig(key: 'image_full_url'), type: 'shop')"
                          :name="$isTheShopsOwner ? $order?->seller?->shop?->name : getInHouseShopConfig(key:'name')" :at="$slug ? route('vendor-shop', ['slug' => $slug]) : null"
                          :what="translate('the_shop_of_this_order')" :stars="(float) $avg_rating" :count="$rating_count" :facts="countOf('product', $product_count)" scene="chat"
                          :closed="$isTemporaryClosed ? translate('Temporary_OFF') : ($isOnVacation ? translate('closed_now') : null)">
                    <div class="lk-who__do">
                        <button type="button" class="lk-btn is-main" data-toggle="modal" data-target="#chatting_modal" @if (!$canChat) disabled @endif>
                            <x-lk.icon name="message" />{{ translate('chat_with_vendor') }}
                        </button>
                    </div>
                    @if (!$canChat)<p class="lk-who__facts">{{ translate('the_shop_takes_no_messages_while_it_is_closed') }}</p>@endif
                </x-lk.who>
            </section>
        </div>
    </div>

    @include('layouts.front-end.partials.modal._chatting', [
        'seller' => $order->seller,
        'user_type' => $order->seller_is,
    ])
@endsection
