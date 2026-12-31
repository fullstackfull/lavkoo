@extends('layouts.seller.app')

@section('title', translate('nav_price_history'))

@php
    use App\Models\ProductPriceChange;
    use App\Services\SellerCenter\Moment;

    $of = static fn (?string $source): string => route('seller.pricing.history', array_filter(['source' => $source, 'product_id' => $productId]));
@endphp

@section('content')
    <div class="k-post">
        <x-k.page-header :title="translate('nav_price_history')" :subtitle="translate('who_changed_which_price_and_from_what_to_what')" :back="route('seller.pricing.index')" :backLabel="translate('nav_pricing')" />

        <x-k.data-view :searchable="false">
            <x-slot:quick>
                <a class="k-quick" href="{{ $of(null) }}" @if ($source === null) aria-current="true" @endif>{{ translate('all') }}</a>
                @foreach (ProductPriceChange::SOURCES as $one)<a class="k-quick" href="{{ $of($one) }}" @if ($source === $one) aria-current="true" @endif>{{ translate($one) }}</a>@endforeach
            </x-slot:quick>
            @if ($productId)<x-slot:filters><x-k.chip :key="translate('product')" :without="route('seller.pricing.history', array_filter(['source' => $source]))">{{ ($goods[$productId] ?? null)?->getRawOriginal('name') ?: '#' . $productId }}</x-k.chip></x-slot:filters> @endif

            @if ($state === 'normal')
                <ol class="k-pile__same">
                    @foreach ($changes as $change)
                        @php $product = $goods[$change->product_id] ?? null; @endphp
                        <li class="k-pile__one is-slip">
                            <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="55" loading="lazy">
                            <div class="k-pile__said">
                                <h3><a href="{{ route('seller.pricing.history', ['product_id' => $change->product_id]) }}" dir="auto">{{ $product?->getRawOriginal('name') ?? translate('a_product_that_was_deleted') . ' ' . $change->product_id }}</a></h3>
                                <p>{{ translate($change->source) }}@if ($change->actor_name){{ translate('list_comma') }}<bdi>{{ $change->actor_name }}</bdi>@endif{{ translate('list_comma') }}{{ Moment::stamp($change->created_at, true) }}</p>
                                @if ($change->reason)<p dir="auto">{{ translateIfKnown($change->reason) }}</p>@endif
                            </div>
                            <div class="k-diary__changes"><span class="k-chip">
                                @if ($change->isFirstPrice()){{ translate('its_first_price') }}@else<del class="k-num">{{ productMoney(product: $product, amount: $change->previous_price) }}</del>@endif
                                <b class="k-num">{{ productMoney(product: $product, amount: $change->new_price) }}</b>
                            </span></div>
                        </li>
                    @endforeach
                </ol>
                <x-slot:pager><x-sc.pager :paginator="$changes" /></x-slot:pager>
            @elseif ($state === 'no_results')
                <x-k.empty scene="search_none" :title="translate('no_price_was_changed_this_way')"><x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.pricing.history') }}">{{ translate('clear_all_filters') }}</a></x-slot:action></x-k.empty>
            @else
                <x-k.empty scene="ticket" :title="translate('no_price_changes_yet')" />
            @endif
        </x-k.data-view>
    </div>
@endsection
