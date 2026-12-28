{{-- One bought piece, small: at the head of a window or of a form about it. --}}
@php($pieceOnSale = $detail?->productAllStatus)
<div class="lk-piece">
    @if (isset($pieceOnSale))
        <x-lk.arch class="lk-piece__photo" :href="route('product', $pieceOnSale->slug)" :src="getStorageImages(path: $pieceOnSale->thumbnail_full_url, type: 'product')" :width="144" :height="180" tabindex="-1" aria-hidden="true" />
        <div>
            <a class="lk-piece__name" dir="auto" href="{{ route('product', [$pieceOnSale->slug]) }}">{{ Str::limit($pieceOnSale->name, 60) }}</a>
            <p>
                @if ($detail->variant)<bdi>{{ $detail->variant }}</bdi>@endif
                <bdi>{{ $detail->qty }} × {{ webCurrencyConverter(amount: $detail->price) }}</bdi>
                <time datetime="{{ $detail->created_at }}">{{ dateForItsReaders(date: $detail->created_at, format: 'j F Y') }}</time>
            </p>
        </div>
    @else
        <p>{{ translate('product_not_found') }}</p>
    @endif
</div>
