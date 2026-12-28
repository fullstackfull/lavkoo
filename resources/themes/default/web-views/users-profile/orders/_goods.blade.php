{{-- The first things of an order, each in its niche, and how many more there are. --}}
@php($shown = $order->details->take($most ?? 3))
<span class="lk-goods" aria-hidden="true">
    @foreach ($shown as $detail)
        <x-lk.arch :src="getStorageImages(path: $detail?->productAllStatus?->thumbnail_full_url, type: 'product')" :width="120" :height="150" :early="$early ?? false" />
    @endforeach
    @if ($order->details->count() > $shown->count())<bdi class="lk-goods__more">+{{ $order->details->count() - $shown->count() }}</bdi>@endif
</span>
