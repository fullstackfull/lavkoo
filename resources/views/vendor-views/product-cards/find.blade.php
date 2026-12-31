@extends('layouts.vendor.app')

@section('title', translate('i_sell_this_too'))

@section('content')
    <x-k.area name="cards" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('i_sell_this_too')" :subtitle="translate($product ? 'which_of_these_is_the_same_article' : 'choose_your_product_first')"
                         :back="$product ? route('vendor.products.cards.find') : route('vendor.products.cards.index')" />

        @if ($product)
            <section class="k-pane k-stands mb-3">
                <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="54" height="64">
                <div><small>{{ translate('your_product') }}</small><h2 dir="auto">{{ $product->nameForItsReader() }}</h2><p>@if ($product->barcode){{ translate('barcode') }} <bdi class="k-num">{{ $product->barcode }}</bdi>@else{{ translate('it_has_no_barcode_search_by_name') }}@endif</p></div>
            </section>
        @endif

        <x-k.data-view class="k-twins" search-name="words" :search-placeholder="translate('name_or_barcode')" :search-value="$words">
            @forelse ($found as $one)
                <article class="k-stands">
                    <img src="{{ getStorageImages(path: $one->thumbnail_full_url, type: 'backend-product') }}" alt="" width="54" height="64" loading="lazy">
                    <div>
                        <h3 dir="auto">{{ $one->nameForItsReader() }}</h3>
                        <p>@if ($one->brand)<span dir="auto">{{ $one->brand->name }}</span> <span aria-hidden="true">·</span> @endif<bdi class="k-num">{{ $one->barcode ?: translate('no_barcode') }}</bdi></p>
                    </div>
                    @if ($product)
                        <form method="post" action="{{ route('vendor.products.cards.ask') }}">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $product->id }}"><input type="hidden" name="with_product_id" value="{{ $one->id }}">
                            <x-k.button type="submit" size="sm">{{ translate('it_is_the_same') }}</x-k.button>
                        </form>
                    @else
                        <x-k.button size="sm" :href="route('vendor.products.cards.find', ['product' => $one->id])">{{ translate('choose') }}</x-k.button>
                    @endif
                </article>
            @empty
                <x-k.empty scene="bottle_empty" :title="translate($product && $words === '' ? 'nobody_else_sells_an_article_of_this_barcode' : 'nothing_by_this_name')" :text="$product ? translate('search_by_another_word_of_the_name') : null" />
            @endforelse
        </x-k.data-view>
    </div>
@endsection
