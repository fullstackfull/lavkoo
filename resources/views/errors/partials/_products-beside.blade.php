@use('App\Services\Catalogue\ProductsBesideAMissingPage')
@php($beside = ProductsBesideAMissingPage::after($exception ?? null))
@if ($beside->isNotEmpty())
    <section class="lk-lone__else">
        <h2>{{ $heading }}</h2>
        <ul class="lk-lone__goods">
            @foreach ($beside as $product)
                <li><a href="{{ route('product', $product->slug) }}"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}" alt="" loading="lazy" width="120" height="120"><span>{{ $product->name }}</span></a></li>
            @endforeach
        </ul>
    </section>
@endif
