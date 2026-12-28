@extends('layouts.admin.app')

@section('title', translate('product_moderation'))

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('product_moderation')" :subtitle="translate('approve_reject_or_request_changes_with_a_reason_the_seller_can_see')">
            <x-slot:actions>
                <form class="k-callup" action="{{ route('admin.marketplace.product-moderation.index') }}" method="get">
                    <label class="visually-hidden" for="product">{{ translate('product_id') }}</label>
                    <input type="number" class="form-control" id="product" name="product" min="1" required value="{{ $askedFor }}" placeholder="{{ translate('product_id') }}">
                    <button class="k-btn k-btn--secondary">{{ translate('show_the_product') }}</button>
                </form>
            </x-slot:actions>
        </x-k.page-header>

        @if ($shown)
            <div class="k-judged">
                @include('admin-views.marketplace.partials._product-in-the-shop', ['product' => $shown])
                @include('admin-views.marketplace.partials._product-verdict', ['product' => $shown])
            </div>
        @else
            <x-k.empty :scene="$askedFor ? 'search_none' : 'shelf'" :title="$askedFor ? translate('product_not_found') : translate('nothing_waits_for_a_look')" :text="translate('call_a_product_by_its_number_to_look_at_it_and_decide')" />
        @endif

        @if ($waiting->isNotEmpty())
            <section class="k-tolook">
                <h2 class="k-title">{{ translate('products_that_wait_for_a_look') }} <span class="k-num">{{ number_format($howMany) }}</span></h2>
                <ol>
                    @foreach ($waiting as $one)
                        <li>
                            <a href="{{ route('admin.marketplace.product-moderation.index', ['product' => $one->id]) }}" @if ($shown?->id === $one->id) aria-current="true" @endif>
                                <img src="{{ getStorageImages(path: $one->thumbnail_full_url, type: 'backend-product') }}" alt="" width="96" height="116" loading="lazy">
                                <span dir="auto">{{ $one->name }}</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>
@endsection
