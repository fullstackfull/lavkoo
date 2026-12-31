@extends('layouts.front-end.app')

@section('title', translate('Restock_Requests'))

@section('content')
    <x-lk.room :title="translate('Restock_Requests')" :text="translate('we_tell_you_as_soon_as_it_is_back')">
        @if (count($restockProducts) > 0)
            <x-slot:end>
                <x-lk.button kind="text" class="call-route-alert lk-waits__all" :data-route="route('user-restock-request-delete')" :data-message="translate('we_will_not_tell_you_when_any_of_them_is_back')">{{ translate('stop_waiting_for_all_of_them') }}</x-lk.button>
            </x-slot:end>
            <ul class="lk-queue">
                @foreach ($restockProducts as $restockProduct)
                    @php
                        $product = $restockProduct?->product;
                        $ways = collect(json_decode($product?->variation ?? '[]', true) ?: []);
                        $way = $restockProduct['variant'] ? $ways->firstWhere('type', $restockProduct['variant']) : null;
                        $unitPrice = $way['price'] ?? $product?->unit_price;
                        $isBack = $way ? ($way['qty'] ?? 0) > 0 : ($product && !\App\Services\Theme\ProductCard::isSoldOut(product: $product));
                        $since = $restockProduct->restockProductCustomers->first()?->created_at ?? $restockProduct['created_at'];
                        $isCheaper = getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0;
                        $address = $product?->slug ? route('product', $product->slug) : route('products');
                    @endphp
                    <li @class(['lk-queued lk-pane', 'is-back' => $isBack])>
                        <a class="lk-queued__photo" href="{{ $address }}" tabindex="-1" aria-hidden="true"><img {{ sizedPicture(getStorageImages(path: $product?->thumbnail_full_url, type: 'product'), sizes: '120px') }} alt="" width="120" height="120" loading="lazy"></a>
                        <div class="lk-queued__said">
                            <span class="lk-queued__state"><x-lk.icon :name="$isBack ? 'check-circle' : 'hourglass'" /><span>@if ($isBack){{ translate('it_is_back') }}@else{{ translate('you_have_waited_since') }} <bdi>{{ dateForItsReaders(date: $since, format: 'd F') }}</bdi>@endif</span></span>
                            <h2><a href="{{ $address }}">{{ $product?->name }}</a></h2>
                            @if ($restockProduct['variant'])
                                <small>{{ translate('variant') }}: <bdi>{{ $restockProduct['variant'] }}</bdi></small>
                            @elseif (getWebConfig(name: 'product_brand') && $product?->brand)
                                <small>{{ translate('brand') }}: <bdi>{{ $product->brand->name }}</bdi></small>
                            @endif
                            <x-lk.price :now="$isCheaper ? getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $unitPrice) : webCurrencyConverter(amount: $unitPrice)" :before="$isCheaper ? webCurrencyConverter(amount: $unitPrice) : null" />
                            <div class="lk-queued__do">
                                @if ($isBack)<x-lk.button kind="quiet" small :href="$address">{{ translate('look_at_it') }}</x-lk.button>@endif
                                <x-lk.button kind="text" small data-by-post :href="route('user-restock-request-delete', ['id' => $restockProduct['id']])">{{ translate('do_not_wait_any_more') }}</x-lk.button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4" id="paginator-ajax"><x-lk.pager :pages="$restockProducts" /></div>
        @else
            <x-lk.empty scene="hourglass" :title="translate('you_are_waiting_for_nothing')" :text="translate('is_something_sold_out_press_tell_me_on_its_page_and_it_stands_here_until_it_is_back')">
                <x-lk.button kind="main" :href="route('products')">{{ translate('explore_more') }}</x-lk.button>
            </x-lk.empty>
        @endif
    </x-lk.room>
@endsection
