@extends('layouts.front-end.app')

@section('title', translate('Payment_failed'))

@section('content')
    <x-lk.area name="buying" />
    @php($waiting = \App\Utils\CartManager::getCartListQuery(type: 'checked'))
    <div class="container lk-buys lk-buys-end">
        <div class="lk-placed">
            <x-lk.scene name="rings_apart" :height="140" early />
            <h1 class="lk-placed__title">{{ translate('the_payment_did_not_go_through') }}</h1>
            <p class="lk-placed__text">{{ translate('the_payment_did_not_complete_and_no_order_was_placed') }}.@if ($waiting->count() > 0) {{ translate('your_cart_is_untouched_so_you_can_try_again_or_pick_a_different_payment_method') }}.@endif</p>
            @if ($waiting->count() > 0)
                <ul class="lk-placed__waiting" aria-label="{{ translate('my_cart') }}">
                    @foreach ($waiting->take(4) as $cartItem)
                        <li><x-lk.arch :src="getStorageImages(path: $cartItem?->product?->thumbnail_full_url, type: 'product')" :alt="$cartItem['name']" :width="72" :height="90" /></li>
                    @endforeach
                    @if ($waiting->count() > 4)<li class="is-more"><bdi>+{{ $waiting->count() - 4 }}</bdi></li>@endif
                </ul>
            @endif
            <div class="lk-placed__do">
                @if ($waiting->count() > 0)
                    <x-lk.button kind="main" wide :href="route('checkout-payment')">{{ translate('try_payment_again') }}</x-lk.button>
                    <x-lk.button wide :href="route('shop-cart')">{{ translate('review_cart') }}</x-lk.button>
                @endif
                {{-- With nothing left in the basket it was the rest of an order or the wallet that was being paid. --}}
                <x-lk.button :kind="$waiting->count() > 0 ? 'text' : 'main'" :wide="$waiting->count() === 0" :href="route('home')">{{ translate('continue_shopping') }}</x-lk.button>
            </div>
        </div>
    </div>
@endsection
